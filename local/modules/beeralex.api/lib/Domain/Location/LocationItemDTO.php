<?php

namespace Beeralex\Api\Domain\Location;

use Beeralex\Core\Http\Resources\Resource;

/**
 * Найденная локация. Стандартные локации Bitrix заполняют id, code, name, type, path;
 * DaData добавляет guid, координаты, индекс, часовой пояс и разбор адреса.
 *
 * @property 'bitrix'|'dadata' $provider
 * @property string|null $id                ID локации Bitrix (у DaData null)
 * @property string|null $code              Код локации Bitrix (только у провайдера bitrix)
 * @property string $name
 * @property string $fullName
 * @property string|null $unrestrictedValue Полный адрес одной строкой (DaData)
 * @property string|null $type              country|region|subregion|city|village
 * @property string[] $path                 Вышестоящие уровни от крупного к мелкому, без самой локации
 * @property string|null $guid              ФИАС-идентификатор населённого пункта (для ApiShip — cityGuid)
 * @property string|null $fiasId
 * @property string|null $kladrId
 * @property int|null $fiasLevel
 * @property string|null $postalCode
 * @property string|null $countryIso
 * @property string|null $federalDistrict
 * @property LocationAreaDTO|null $region
 * @property LocationAreaDTO|null $area
 * @property LocationAreaDTO|null $city
 * @property LocationAreaDTO|null $settlement
 * @property LocationDTO|null $location     Координаты
 * @property string|null $timezone
 * @property string|null $okato
 * @property string|null $oktmo
 * @property string|null $geonameId
 * @property int|null $population
 * @property int|null $capitalMarker        0 — не центр, 1 — центр района, 2 — центр региона, 3 — центр района региона
 */
class LocationItemDTO extends Resource
{
    /**
     * @param array<string,mixed> $item элемент $arResult['ITEMS'] компонента beeralex:location
     */
    public static function make(array $item): static
    {
        return new static([
            'provider' => (string)($item['PROVIDER'] ?? ''),
            'id' => $item['ID'] ?? null,
            'code' => $item['CODE'] ?? null,
            'name' => (string)($item['NAME'] ?? ''),
            'fullName' => (string)($item['FULL_NAME'] ?? ''),
            'unrestrictedValue' => $item['UNRESTRICTED_VALUE'] ?? null,
            'type' => $item['TYPE'] ?? null,
            'path' => array_values((array)($item['PATH'] ?? [])),
            'guid' => $item['GUID'] ?? null,
            'fiasId' => $item['FIAS_ID'] ?? null,
            'kladrId' => $item['KLADR_ID'] ?? null,
            'fiasLevel' => $item['FIAS_LEVEL'] ?? null,
            'postalCode' => $item['POSTAL_CODE'] ?? null,
            'countryIso' => $item['COUNTRY_ISO'] ?? null,
            'federalDistrict' => $item['FEDERAL_DISTRICT'] ?? null,
            'region' => self::area($item['REGION'] ?? null),
            'area' => self::area($item['AREA'] ?? null),
            'city' => self::area($item['CITY'] ?? null),
            'settlement' => self::area($item['SETTLEMENT'] ?? null),
            'location' => isset($item['LATITUDE'], $item['LONGITUDE'])
                ? LocationDTO::make(['LATITUDE' => $item['LATITUDE'], 'LONGITUDE' => $item['LONGITUDE']])
                : null,
            'timezone' => $item['TIMEZONE'] ?? null,
            'okato' => $item['OKATO'] ?? null,
            'oktmo' => $item['OKTMO'] ?? null,
            'geonameId' => $item['GEONAME_ID'] ?? null,
            'population' => $item['POPULATION'] ?? null,
            'capitalMarker' => $item['CAPITAL_MARKER'] ?? null,
        ]);
    }

    private static function area(?array $area): ?LocationAreaDTO
    {
        return $area ? LocationAreaDTO::make($area) : null;
    }
}
