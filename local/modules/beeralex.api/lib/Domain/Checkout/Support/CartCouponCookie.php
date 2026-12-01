<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Support;

use Bitrix\Main\Context;

/**
 * Cookie cart_coupon: SPA запоминает применённый промокод. Читается из JS, поэтому не httpOnly.
 * Те же имя и срок, что у BasketController, чтобы корзина и оформление вели себя одинаково.
 */
class CartCouponCookie
{
    public const NAME = 'cart_coupon';
    public const TTL = 60 * 60 * 24 * 30;

    public static function set(string $coupon): void
    {
        static::write($coupon, time() + static::TTL);
    }

    public static function clear(): void
    {
        static::write('', time() - 3600);
    }

    protected static function write(string $value, int $expires): void
    {
        global $APPLICATION;

        // set_cookie($name, $value, $time, $folder, $domain, $secure, $spread, $name_prefix, $httpOnly)
        $APPLICATION->set_cookie(
            static::NAME,
            $value,
            $expires,
            '/',
            false,
            Context::getCurrent()->getRequest()->isHttps(),
            true,
            false,
            false
        );
    }
}
