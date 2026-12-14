<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

/**
 * ID заказа ApiShip. По документации это string|number (обычные заказы — int64,
 * заказы внешнего трекинга — UUID), поэтому в модуле он везде хранится строкой.
 */
final class ApiShipOrderId
{
    public const MAX_LENGTH = 64;

    /** Пустая строка — ID нет или он некорректен. */
    public static function normalize(mixed $value): string
    {
        if (is_int($value)) {
            return $value > 0 ? (string)$value : '';
        }
        if (is_float($value) && $value > 0 && floor($value) === $value) {
            return sprintf('%.0f', $value);
        }
        if (!is_string($value)) {
            return '';
        }

        $value = trim($value);
        if ($value === '' || $value === '0' || strlen($value) > static::MAX_LENGTH || preg_match('~[\s/?#]~', $value)) {
            return '';
        }

        return $value;
    }
}
