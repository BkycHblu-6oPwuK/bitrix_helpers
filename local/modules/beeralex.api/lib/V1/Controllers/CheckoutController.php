<?php

declare(strict_types=1);

namespace Beeralex\Api\V1\Controllers;

use Beeralex\Api\ApiProcessResultTrait;
use Beeralex\Api\ApiResult;
use Beeralex\Core\Service\FileService;
use Bitrix\Main\Engine\Controller;
use Beeralex\Api\Domain\Services\RequestService;

/**
 * Оформление заказа. Все действия, кроме get, выполняет компонент beeralex:sale.order.ajax через его ajax.php:
 * контроллер ставит soa-action и параметры в запрос, компонент отвечает через ApiResult.
 * Действия корзины и купона живут в трейтах beeralex.api (Domain/Checkout/Traits). Все изменяющие запросы
 * — POST: штатный компонент читает выбор доставки, оплаты и свойства из запроса только при POST.
 * Локация определяется не действием, а при создании заказа на каждом запросе (трейт ResolvesLocation).
 */
class CheckoutController extends Controller
{
    use ApiProcessResultTrait;
    protected RequestService $requestService;

    protected function init() 
    {
        parent::init();
        $this->requestService = \service(RequestService::class);
    }

    public function configureActions()
    {
        $public = ['prefilters' => []];

        return [
            'get' => $public,
            'refresh' => $public,
            'store' => $public,
            'basketAdd' => $public,
            'basketUpdate' => $public,
            'basketRemove' => $public,
            'basketClear' => $public,
            'couponApply' => $public,
            'couponRemove' => $public,
        ];
    }

    public function getAction()
    {
        return $this->process(function () {
            \service(FileService::class)->includeFile('v1.checkout.index');
            return \service(ApiResult::class);
        });
    }

    public function refreshAction()
    {
        return $this->runOrderAction('refreshOrderAjax');
    }

    public function storeAction()
    {
        return $this->runOrderAction('saveOrderAjax');
    }

    public function basketAddAction(int $offerId, int $quantity = 1)
    {
        return $this->runOrderAction('basketAdd', ['offerId' => $offerId, 'quantity' => $quantity]);
    }

    public function basketUpdateAction(int $offerId, int $quantity)
    {
        return $this->runOrderAction('basketUpdate', ['offerId' => $offerId, 'quantity' => $quantity]);
    }

    public function basketRemoveAction(int $offerId)
    {
        return $this->runOrderAction('basketRemove', ['offerId' => $offerId]);
    }

    public function basketClearAction()
    {
        return $this->runOrderAction('basketClear');
    }

    public function couponApplyAction(string $coupon)
    {
        return $this->runOrderAction('couponApply', ['coupon' => $coupon]);
    }

    public function couponRemoveAction()
    {
        return $this->runOrderAction('couponRemove');
    }

    /**
     * Выполняет действие компонента оформления. Параметры кладутся в запрос явно: компонент читает их
     * из $request, а привязанные аргументы действия там могут отсутствовать (например, при JSON-теле).
     *
     * @param array<string,scalar> $params
     */
    protected function runOrderAction(string $action, array $params = [])
    {
        return $this->process(function () use ($action, $params) {
            $request = $this->getRequest();
            $requestParams = [];
            foreach ($params as $name => $value) {
                $requestParams[$name] = $value;
            }
            $requestParams['via_ajax'] = 'Y';
            $requestParams['soa-action'] = $action;
            $this->requestService->setRequestValues($request, $requestParams);
            \service(FileService::class)->includeFile('ajax', [], '/local/components/beeralex/sale.order.ajax/');

            return \service(ApiResult::class);
        });
    }
}
