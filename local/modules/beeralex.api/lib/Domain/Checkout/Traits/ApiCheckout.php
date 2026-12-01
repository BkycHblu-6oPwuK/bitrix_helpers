<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

use Beeralex\Api\ApiResult;
use Beeralex\Api\Domain\Checkout\Exception\CheckoutResponseSent;
use Beeralex\Catalog\Service\OrderService;
use Bitrix\Main\Error;
use Bitrix\Main\Loader;
use Bitrix\Main\Result;
use Bitrix\Main\Type\IRequestFilter;

/**
 * Основа API-оформления заказа для наследника bitrix:sale.order.ajax. Подключается всегда, остальные трейты
 * из этой папки опираются на него.
 *
 * Что даёт:
 *  - ответ через ApiResult вместо печати JSON: {@see showAjaxAnswer()}, {@see abortWithError()};
 *  - завершение ответа исключением вместо die(): {@see CheckoutResponseSent};
 *  - загрузку трейтов по соглашению: для каждого подключённого трейта вызывается bootИмяТрейта(),
 *    если он есть. Именно там трейт регистрирует свои действия, события и требуемые модули;
 *  - реестр собственных действий soa-action: {@see registerCheckoutActions()}. Они вызываются напрямую
 *    и не зависят от того, какие действия знает штатный диспетчер компонента;
 *  - помощники: чтение запроса, свойства заказа, перехват исключений.
 *
 * Хост-класс: наследник \SaleOrderAjax. Своё действие — это метод `<имя>Action()`, зарегистрированный в boot.
 *
 * @property \Bitrix\Main\HttpRequest $request
 * @property array $arParams
 * @property array $arResult
 * @property \Bitrix\Sale\Order|null $order
 */
trait ApiCheckout
{
    protected ApiResult $apiResult;
    protected OrderService $orderService;

    /** @var array<string,true> */
    protected array $checkoutActions = [];

    /** @var array<class-string,string[]> */
    private static array $checkoutTraitsCache = [];

    public function executeComponent()
    {
        $this->initCheckout();

        try {
            return parent::executeComponent();
        } catch (CheckoutResponseSent) {
            // Ответ записан в ApiResult. Штатный компонент после doAction() возвращает режим совместимости
            // скидок, а при die() этого не требовалось; здесь запрос продолжается, поэтому делаем это сами.
            $this->restoreDiscountCompatibility();

            return null;
        }
    }

    protected function restoreDiscountCompatibility(): void
    {
        if (class_exists(\Bitrix\Sale\Compatible\DiscountCompatibility::class)) {
            \Bitrix\Sale\Compatible\DiscountCompatibility::revertUsageCompatible();
        }
    }

    protected function initCheckout(): void
    {
        Loader::requireModule('beeralex.catalog');

        $this->apiResult = \service(ApiResult::class);
        $this->orderService = \service(OrderService::class);

        foreach ($this->checkoutTraits() as $trait) {
            $boot = 'boot' . (new \ReflectionClass($trait))->getShortName();
            if (method_exists($this, $boot)) {
                $this->{$boot}();
            }
        }
    }

    /**
     * Все трейты класса, его родителей и трейтов трейтов.
     *
     * @return string[]
     */
    protected function checkoutTraits(): array
    {
        return static::$checkoutTraitsCache[static::class] ??= $this->collectTraits(static::class);
    }

    /** @return string[] */
    private function collectTraits(string $class): array
    {
        $found = [];
        $visit = static function (string $trait) use (&$visit, &$found): void {
            $found[$trait] = true;
            foreach (class_uses($trait) ?: [] as $nested) {
                $visit($nested);
            }
        };

        for ($c = $class; $c !== false; $c = get_parent_class($c)) {
            foreach (class_uses($c) ?: [] as $trait) {
                $visit($trait);
            }
        }

        return array_keys($found);
    }

    /** @param string[] $names имена без суффикса Action: ['basketAdd'] -> basketAddAction() */
    protected function registerCheckoutActions(array $names): void
    {
        foreach ($names as $name) {
            $this->checkoutActions[$name] = true;
        }
    }

    protected function hasCheckoutAction(string $action): bool
    {
        return isset($this->checkoutActions[$action]) && method_exists($this, $action . 'Action');
    }

    /**
     * Имя действия берётся из запроса; собственные действия принимаются здесь, остальное решает штатный компонент.
     */
    protected function prepareAction()
    {
        $action = (string)$this->request->get($this->arParams['ACTION_VARIABLE'] ?? 'soa-action');
        if ($this->hasCheckoutAction($action)) {
            return $action;
        }

        $parent = get_parent_class($this);
        if ($parent !== false && method_exists($parent, 'prepareAction')) {
            return parent::prepareAction();
        }

        return $action !== '' ? $action : 'processOrder';
    }

    protected function doAction($action)
    {
        if ($this->hasCheckoutAction((string)$action)) {
            $this->arResult['POST'] = []; // как в штатном doAction, для шаблонов
            $this->{$action . 'Action'}();

            return;
        }

        parent::doAction($action);
    }

    /**
     * Вместо печати JSON и die(): ответ приводится к виду API и записывается в ApiResult.
     * Выполнение прерывается, как после die() в штатном компоненте.
     *
     * @see normalizeAnswer() как штатные ответы превращаются в page и errors
     */
    protected function showAjaxAnswer($result)
    {
        foreach (GetModuleEvents('sale', 'OnSaleComponentOrderShowAjaxAnswer', true) as $event) {
            ExecuteModuleEventEx($event, [&$result]);
        }

        ['page' => $page, 'errors' => $errors] = $this->normalizeAnswer($result);

        foreach ($errors as $error) {
            $this->apiResult->addError(new Error($error['message'], $error['code']));
        }
        if ($page !== []) {
            $this->apiResult->mergePageData($page);
        }

        throw new CheckoutResponseSent();
    }

    /**
     * Контракт ответов оформления для клиента (data.page):
     *  - checkout      — состояние заказа (JS_DATA), ответ на get/refresh и на действия с корзиной и купоном;
     *  - redirectUrl, orderId — заказ создан;
     *  - blockErrors, blockWarnings — сообщения штатного компонента по блокам (AUTH, REGION, DELIVERY, ...);
     *  - остальные ключи передаются как есть.
     * Ошибки уходят в errors ApiResult (статус error). Для штатных ответов:
     *  - ['error' => строка|массив] — ошибка;
     *  - ['order' => ['ERROR' => [блок => [сообщения]]]] — ошибки сохранения заказа, код ошибки — имя блока;
     *  - ['order' => ['REDIRECT_URL' => ..., 'ID' => ...]] — заказ создан;
     *  - ['order' => <остальное>] — состояние заказа.
     *
     * @return array{page: array<string,mixed>, errors: array<int,array{message:string,code:string}>}
     */
    protected function normalizeAnswer(mixed $result): array
    {
        if (!is_array($result)) {
            // штатный enterCoupon при неудаче передаёт строку с купоном
            return ['page' => [], 'errors' => [['message' => 'Не удалось применить промокод', 'code' => 'coupon']]];
        }

        $page = [];
        $errors = [];

        if (!empty($result['error'])) {
            $message = is_array($result['error']) ? implode('; ', $result['error']) : (string)$result['error'];
            $errors[] = ['message' => $message, 'code' => (string)($result['errorCode'] ?? '')];
        }
        unset($result['error'], $result['errorCode']);

        if (array_key_exists('order', $result)) {
            $order = $result['order'];
            unset($result['order']);

            if (is_array($order) && isset($order['ERROR'])) {
                foreach ((array)$order['ERROR'] as $block => $messages) {
                    foreach ((array)$messages as $message) {
                        $errors[] = ['message' => (string)$message, 'code' => (string)$block];
                    }
                }
            } elseif (is_array($order) && isset($order['REDIRECT_URL'])) {
                $page['redirectUrl'] = $order['REDIRECT_URL'];
                $page['orderId'] = $order['ID'] ?? null;
            } elseif ($order !== null) {
                $page['checkout'] = $order;
            } else {
                $page['checkout'] = null;
            }
        }

        return ['page' => $page + $result, 'errors' => $errors];
    }

    protected function abortWithError(string $message, string $code = ''): never
    {
        $this->showAjaxAnswer(['error' => $message, 'errorCode' => $code]);

        throw new CheckoutResponseSent();
    }

    /** Прерывает ответ с первой ошибкой результата или запасным текстом. */
    protected function abortWithResult(Result $result, string $fallbackMessage, string $code = ''): never
    {
        $error = $result->getErrors()[0] ?? null;

        $this->abortWithError($error?->getMessage() ?: $fallbackMessage, (string)($error?->getCode() ?: $code));
    }

    /**
     * Выполняет callback; исключение превращается в ответ с ошибкой, подробности уходят в лог.
     * abortWithError вызывается вне try, чтобы CheckoutResponseSent не попал в catch.
     */
    protected function attempt(callable $callback, string $message, string $code = ''): mixed
    {
        try {
            return $callback();
        } catch (CheckoutResponseSent $e) {
            throw $e;
        } catch (\Throwable $e) {
            \AddMessage2Log('beeralex.api checkout: ' . $e->getMessage(), 'beeralex.api');
        }

        $this->abortWithError($message, $code);
    }

    protected function requestInt(string $key, int $default = 0): int
    {
        $value = $this->request->get($key);

        return is_numeric($value) ? (int)$value : $default;
    }

    protected function requestString(string $key): string
    {
        $value = $this->request->get($key);

        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * Свойства заказа типа плательщика по коду: CODE => поля свойства (ID, TYPE, ...).
     *
     * @return array<string,array<string,mixed>>
     */
    protected function getOrderPropertyList(?int $personTypeId = null): array
    {
        return $this->orderService->getPropertyList($personTypeId ?: null);
    }

    /**
     * Тип плательщика: у созданного заказа, иначе из запроса, иначе первый тип сайта (как в штатном
     * autoRegisterUser). Заказа может ещё не быть: регистрация идёт до его создания.
     */
    protected function resolvePersonTypeId(): ?int
    {
        $id = (int)($this->order?->getPersonTypeId() ?? 0) ?: $this->requestInt('PERSON_TYPE');
        if ($id > 0) {
            return $id;
        }

        foreach (\Bitrix\Sale\PersonType::load($this->getSiteId()) as $type) {
            return (int)$type['ID'];
        }

        return null;
    }

    /**
     * Свойства заказа по коду с значением из запроса: CODE => поля + VALUE.
     *
     * @return array<string,array<string,mixed>>
     */
    protected function getOrderProperties()
    {
        $values = $this->getPropertyValuesFromRequest();
        $result = [];
        foreach ($this->getOrderPropertyList($this->resolvePersonTypeId()) as $code => $prop) {
            $result[$code] = array_merge($prop, ['VALUE' => $values[(int)$prop['ID']] ?? null]);
        }

        return $result;
    }

    /**
     * Записывает значения в объект запроса Bitrix.
     *
     * $this->request (HttpRequest -> ParameterDictionary) доступен только на чтение:
     * offsetSet()/setValues() бросают NotSupportedException. Единственный штатный
     * способ модифицировать значения — addFilter(), который внутри вызывает
     * защищённый setValuesNoDemand() в обход readonly-механизма.
     *
     * ВАЖНО: HttpRequest::addFilter() переопределён и вызывает фильтр со
     * структурой ['get' => ..., 'post' => ..., 'files' => ..., 'cookie' => ...,
     * 'json' => ...], после чего пересобирает общий набор values из get + post.
     * Поэтому значения нужно подмешивать именно в ветку 'post', иначе они
     * будут затёрты. Дополнительно поддерживаем «плоский» вызов из
     * Request::addFilter() ради совместимости.
     *
     * @param array $values Ассоциативный массив [имя_параметра => значение]
     */
    protected function setRequestValues(array $values): void
    {
        if (empty($values)) {
            return;
        }

        $this->request->addFilter(new class($values) implements IRequestFilter {
            /** @var array */
            private $overrides;

            public function __construct(array $overrides)
            {
                $this->overrides = $overrides;
            }

            public function filter(array $values)
            {
                // Вызов из HttpRequest::addFilter() — структура по источникам.
                if (array_key_exists('post', $values)) {
                    $values['post'] = array_merge((array)$values['post'], $this->overrides);
                    return $values;
                }

                // Плоский вызов из Request::addFilter().
                return array_merge($values, $this->overrides);
            }
        });
    }

    /** Штатный компонент сбрасывает свойство альтернативного ввода локации, нам это не нужно. */
    protected function checkAltLocationProperty(\Bitrix\Sale\Order $order, $useProfileProperties, array $profileProperties) {}
    /** Показ пустой корзины отключён (внутри был редирект). Фронт сам решает, что показывать вместо этого. */
    protected function showEmptyBasket() {}
}
