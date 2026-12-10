<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

use Beeralex\Apiship\Options;

class RequiredSettings
{
    /** @return string[] */
    public static function missing(Options $options): array
    {
        $required = [
            'Логин ApiShip' => $options->login,
            'Пароль ApiShip' => $options->password,
            'Телефон отправителя' => $options->sender['phone'] ?? '',
            'Контактное лицо отправителя' => $options->sender['contactName'] ?? '',
            'Адрес отправителя одной строкой' => $options->sender['addressString'] ?? '',
        ];

        return array_keys(array_filter($required, static fn(string $value): bool => trim($value) === ''));
    }
}
