<?php

use Beeralex\Api\Domain\Checkout\Traits\ApiCheckout;
use Beeralex\Api\Domain\Checkout\Traits\BasketActions;
use Beeralex\Api\Domain\Checkout\Traits\CouponActions;
use Beeralex\Api\Domain\Checkout\Traits\FillsOrderPropsFromUser;
use Beeralex\Api\Domain\Checkout\Traits\ProvidesCheckoutBuilders;
use Beeralex\Api\Domain\Checkout\Traits\RegistersUser;
use Beeralex\Api\Domain\Checkout\Traits\ResolvesLocation;
use Beeralex\Api\Domain\Checkout\Traits\ValidatesOrderBeforeSave;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

CBitrixComponent::includeComponentClass('bitrix:sale.order.ajax');

/**
 * Оформление заказа для API. Поведение собрано из трейтов beeralex.api (Domain/Checkout/Traits):
 * нужна другая регистрация, нет корзины в оформлении — подключите или уберите трейт, см. README там же.
 */
class BeeralexSaleOrderAjax extends SaleOrderAjax
{
    use ApiCheckout;                // ApiResult вместо JSON, загрузка трейтов, реестр действий
    use ProvidesCheckoutBuilders;   // билдеры, createOrder, ответ «заказ целиком»
    use FillsOrderPropsFromUser;    // имя, фамилия, email, телефон из профиля пользователя
    use ValidatesOrderBeforeSave;   // доставка и оплата выбраны
    use BasketActions;              // soa-action: basketAdd, basketUpdate, basketRemove, basketClear
    use CouponActions;              // soa-action: couponApply, couponRemove
    use ResolvesLocation;           // этап createOrder: выбранная локация -> код локации Bitrix
    use RegistersUser;              // регистрация покупателя через beeralex.user

    protected function prepareResultArray()
    {
        $builder = $this->checkoutDtoBuilder();
        // свои билдеры подставляются здесь, например:
        // $builder->setPaymentsBuilder(new MyPaymentsBuilder($this->arPaySystemServiceAll, 0));

        $this->arResult['JS_DATA'] = $builder->build();
    }
}
