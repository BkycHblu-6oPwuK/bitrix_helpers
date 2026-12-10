<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Dto;

use Beeralex\Core\Http\Resources\Resource;

/**
 * Пункт выдачи/приёма заказов (ПВЗ).
 *
 * @property string $id
 * @property string $providerKey
 * @property string $type
 * @property string $availableOperation
 * @property float|null $lat
 * @property float|null $lng
 * @property string $code
 * @property string $postIndex
 * @property string $countryCode
 * @property string $region
 * @property string|null $regionType
 * @property string $area
 * @property string $city
 * @property string $cityGuid
 * @property string|null $cityType
 * @property string|null $community
 * @property string|null $communityGuid
 * @property string|null $communityType
 * @property string $street
 * @property string $streetType
 * @property string $house
 * @property string $block
 * @property string $office
 * @property string $url
 * @property string $email
 * @property string $phone
 * @property string $timetable
 * @property array|null $worktime
 * @property int|null $fittingRoom
 * @property string $name
 * @property array|null $photos
 * @property array|null $metro
 * @property array|null $extra
 * @property int|null $cod
 * @property int|null $paymentCash
 * @property int|null $paymentCard
 * @property int|null $multiplaceDeliveryAllowed
 * @property string $address
 * @property string $description
 * @property array|null $limits
 */
class PointDto extends Resource
{
    public static function make(array $data): static
    {
        return new static([
            'id'                        => (string)($data['id'] ?? ''),
            'providerKey'               => (string)($data['providerKey'] ?? ''),
            'type'                      => (string)($data['type'] ?? ''),
            'availableOperation'        => (string)($data['availableOperation'] ?? ''),
            'lat'                       => isset($data['lat']) ? (float)$data['lat'] : null,
            'lng'                       => isset($data['lng']) ? (float)$data['lng'] : null,
            'code'                      => (string)($data['code'] ?? ''),
            'postIndex'                 => (string)($data['postIndex'] ?? ''),
            'countryCode'               => (string)($data['countryCode'] ?? ''),
            'region'                    => (string)($data['region'] ?? ''),
            'regionType'                => isset($data['regionType']) ? (string)$data['regionType'] : null,
            'area'                      => (string)($data['area'] ?? ''),
            'city'                      => (string)($data['city'] ?? ''),
            'cityGuid'                  => (string)($data['cityGuid'] ?? ''),
            'cityType'                  => isset($data['cityType']) ? (string)$data['cityType'] : null,
            'community'                 => isset($data['community']) ? (string)$data['community'] : null,
            'communityGuid'             => isset($data['communityGuid']) ? (string)$data['communityGuid'] : null,
            'communityType'             => isset($data['communityType']) ? (string)$data['communityType'] : null,
            'street'                    => (string)($data['street'] ?? ''),
            'streetType'                => (string)($data['streetType'] ?? ''),
            'house'                     => (string)($data['house'] ?? ''),
            'block'                     => (string)($data['block'] ?? ''),
            'office'                    => (string)($data['office'] ?? ''),
            'url'                       => (string)($data['url'] ?? ''),
            'email'                     => (string)($data['email'] ?? ''),
            'phone'                     => (string)($data['phone'] ?? ''),
            'timetable'                 => (string)($data['timetable'] ?? ''),
            'worktime'                  => isset($data['worktime']) ? (array)$data['worktime'] : null,
            'fittingRoom'               => isset($data['fittingRoom']) ? (int)$data['fittingRoom'] : null,
            'name'                      => (string)($data['name'] ?? ''),
            'photos'                    => isset($data['photos']) ? (array)$data['photos'] : null,
            'metro'                     => isset($data['metro']) ? (array)$data['metro'] : null,
            'extra'                     => isset($data['extra']) ? (array)$data['extra'] : null,
            'cod'                       => isset($data['cod']) ? (int)$data['cod'] : null,
            'paymentCash'               => isset($data['paymentCash']) ? (int)$data['paymentCash'] : null,
            'paymentCard'               => isset($data['paymentCard']) ? (int)$data['paymentCard'] : null,
            'multiplaceDeliveryAllowed' => isset($data['multiplaceDeliveryAllowed']) ? (int)$data['multiplaceDeliveryAllowed'] : null,
            'address'                   => (string)($data['address'] ?? ''),
            'description'               => (string)($data['description'] ?? ''),
            'limits'                    => isset($data['limits']) ? (array)$data['limits'] : null,
        ]);
    }
}
