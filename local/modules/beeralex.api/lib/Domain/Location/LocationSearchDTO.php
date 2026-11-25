<?php

namespace Beeralex\Api\Domain\Location;

use Beeralex\Core\Http\Resources\Resource;

/**
 * @property 'bitrix'|'dadata' $provider
 * @property LocationItemDTO[] $items
 */
class LocationSearchDTO extends Resource
{
    /**
     * @param array<string,mixed> $arResult результат компонента beeralex:location
     */
    public static function make(array $arResult): static
    {
        return new static([
            'provider' => (string)($arResult['PROVIDER'] ?? ''),
            'items' => array_map([LocationItemDTO::class, 'make'], $arResult['ITEMS'] ?? []),
        ]);
    }
}
