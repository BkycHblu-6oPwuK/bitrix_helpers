<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Location;

/**
 * Выбранная пользователем локация из подсказок (например, beeralex:location), как её присылает клиент
 * в параметре `location` запроса оформления.
 */
final class LocationInput
{
    private const MAX_ADDRESS = 500;

    public function __construct(
        /** Полный адрес, по нему определяется локация Bitrix (unrestrictedValue подсказки). */
        public readonly string $address,
        public readonly string $city = '',
        public readonly string $cityGuid = '',
        public readonly string $postalCode = '',
        public readonly string $countryCode = '',
    ) {}

    /**
     * @param mixed $raw значение $request->get('location'): ассоциативный массив или что-то иное
     * @return self|null null, если локация не передана или нет адреса
     */
    public static function fromRequest(mixed $raw): ?self
    {
        if (!is_array($raw)) {
            return null;
        }

        $address = static::clean($raw['address'] ?? '', static::MAX_ADDRESS);
        if ($address === '') {
            return null;
        }

        return new self(
            $address,
            static::clean($raw['city'] ?? ''),
            static::clean($raw['cityGuid'] ?? '', 64),
            static::clean($raw['postalCode'] ?? '', 16),
            strtoupper(static::clean($raw['countryCode'] ?? '', 2)),
        );
    }

    private static function clean(mixed $value, int $max = 255): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return mb_substr(trim(strip_tags((string)$value)), 0, $max);
    }
}
