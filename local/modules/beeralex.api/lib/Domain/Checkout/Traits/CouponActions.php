<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

use Beeralex\Catalog\Service\Discount\CouponContextService;
use Beeralex\Catalog\Service\Discount\CouponsService;

/**
 * Промокод в оформлении. Скидка пересчитывается, ответ — заказ целиком (в нём блок coupon и новые итоги).
 *
 * Действия (soa-action) и параметры запроса:
 *  - couponApply: coupon
 *  - couponRemove
 *
 * Купон один: применение нового сбрасывает предыдущий (так работает CouponsService).
 *
 * Требует {@see ApiCheckout} и {@see ProvidesCheckoutBuilders}.
 */
trait CouponActions
{
    protected function bootCouponActions(): void
    {
        $this->registerCheckoutActions(['couponApply', 'couponRemove']);
    }

    protected function couponApplyAction(): void
    {
        $coupon = $this->requestString('coupon');
        if ($coupon === '') {
            $this->abortWithError('Введите промокод', 'coupon');
        }

        $result = $this->attempt(
            fn() => $this->getCouponsService()->applyCoupon($coupon),
            'Не удалось применить промокод',
            'coupon'
        );
        if (!$result->isSuccess()) {
            $this->abortWithResult($result, 'Не удалось применить промокод', 'coupon');
        }

        $this->getCouponContextService()->set($coupon);

        $this->respondWithOrder();
    }

    protected function couponRemoveAction(): void
    {
        $this->attempt(
            fn() => $this->getCouponsService()->clearCoupons(),
            'Не удалось отменить промокод',
            'coupon'
        );

        $this->getCouponContextService()->clear();

        $this->respondWithOrder();
    }

    protected function getCouponsService(): CouponsService
    {
        return \service(CouponsService::class);
    }

    protected function getCouponContextService(): CouponContextService
    {
        return service(CouponContextService::class);
    }
}
