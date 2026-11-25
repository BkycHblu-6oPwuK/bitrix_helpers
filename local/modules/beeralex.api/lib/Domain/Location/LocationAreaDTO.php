<?php

namespace Beeralex\Api\Domain\Location;

use Beeralex\Core\Http\Resources\Resource;

/**
 * Уровень адреса: регион, район, город, населённый пункт.
 *
 * @property string $name
 * @property string|null $type       Краткий тип: «г», «обл», «д»
 * @property string|null $typeFull   Полный тип: «город», «область»
 * @property string|null $fiasId
 * @property string|null $kladrId
 * @property string|null $isoCode    Только у региона (RU-MOS)
 */
class LocationAreaDTO extends Resource
{
    /**
     * @param array{NAME?: string, TYPE?: string, TYPE_FULL?: string, FIAS_ID?: string, KLADR_ID?: string, ISO_CODE?: string} $data
     */
    public static function make(array $data): static
    {
        return new static([
            'name' => (string)($data['NAME'] ?? ''),
            'type' => $data['TYPE'] ?? null,
            'typeFull' => $data['TYPE_FULL'] ?? null,
            'fiasId' => $data['FIAS_ID'] ?? null,
            'kladrId' => $data['KLADR_ID'] ?? null,
            'isoCode' => $data['ISO_CODE'] ?? null,
        ]);
    }
}
