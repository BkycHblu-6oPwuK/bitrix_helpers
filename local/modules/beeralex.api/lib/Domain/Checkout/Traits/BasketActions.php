<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

use Beeralex\Api\Domain\Checkout\Exception\CheckoutResponseSent;
use Beeralex\Catalog\Service\Basket\BasketFactory;
use Beeralex\Catalog\Service\Basket\BasketService;
use Beeralex\Catalog\Service\Discount\CouponContextService;
use Bitrix\Main\Result;

/**
 * Действия с корзиной прямо в оформлении. Ответ — пересчитанный заказ целиком (итог, доставки, оплаты),
 * поэтому клиенту не нужен второй запрос после изменения.
 *
 * Действия (soa-action) и параметры запроса:
 *  - basketAdd:    offerId, quantity (по умолчанию 1) — прибавить к количеству
 *  - basketUpdate: offerId, quantity (больше нуля) — установить количество
 *  - basketRemove: offerId
 *  - basketClear
 *
 * Если после изменения корзина пуста, заказ собрать нельзя: ответ — {@see respondWithEmptyBasket()}.
 *
 * Требует {@see ApiCheckout} и {@see ProvidesCheckoutBuilders}.
 */
trait BasketActions
{
    protected function bootBasketActions(): void
    {
        $this->registerCheckoutActions(['basketAdd', 'basketUpdate', 'basketRemove', 'basketClear']);
    }

    protected function basketAddAction(): void
    {
        $offerId = $this->requireOfferId();
        $quantity = max(1, $this->requestInt('quantity', 1));

        $this->changeBasket(static fn(BasketService $basket) => $basket->increment($offerId, $quantity));
    }

    protected function basketUpdateAction(): void
    {
        $offerId = $this->requireOfferId();
        $quantity = $this->requestInt('quantity');
        if ($quantity < 1) {
            $this->abortWithError('Количество должно быть больше нуля', 'basket');
        }

        $this->changeBasket(static fn(BasketService $basket) => $basket->changeProductQuantityInBasket($offerId, $quantity));
    }

    protected function basketRemoveAction(): void
    {
        $offerId = $this->requireOfferId();

        $this->changeBasket(static fn(BasketService $basket) => $basket->remove($offerId));
    }

    protected function basketClearAction(): void
    {
        $this->changeBasket(static fn(BasketService $basket) => $basket->removeAll());
    }

    /**
     * Применяет изменение к корзине, сохраняет её и отвечает заказом. Ошибка изменения или сохранения
     * прерывает ответ с её текстом.
     *
     * @param callable(BasketService):Result $mutation
     */
    protected function changeBasket(callable $mutation): never
    {
        $basket = $this->createBasketService();

        $result = $mutation($basket);
        if ($result->isSuccess()) {
            $result = $basket->save();
        }
        if (!$result->isSuccess()) {
            $this->abortWithResult($result, 'Не удалось изменить корзину', 'basket');
        }

        if (count($basket->getBasket()) === 0) {
            $this->afterBasketEmptied();
            $this->respondWithEmptyBasket();
        }

        $this->respondWithOrder();
    }

    /** Корзина текущего покупателя (по fuser). */
    protected function createBasketService(): BasketService
    {
        return \service(BasketFactory::class)->createBasketServiceForCurrentUser();
    }

    /** Промокод в cookie относится к корзине: пустая корзина — код забываем. */
    protected function afterBasketEmptied(): void
    {
        service(CouponContextService::class)->clear();
    }

    /** Ответ при пустой корзине: заказа нет. Переопределите, если клиенту нужен другой формат. */
    protected function respondWithEmptyBasket(): never
    {
        $this->showAjaxAnswer(['order' => null, 'isBasketEmpty' => true]);

        throw new CheckoutResponseSent();
    }

    protected function requireOfferId(): int
    {
        $offerId = $this->requestInt('offerId');
        if ($offerId <= 0) {
            $this->abortWithError('Не указан товар', 'basket');
        }

        return $offerId;
    }
}
