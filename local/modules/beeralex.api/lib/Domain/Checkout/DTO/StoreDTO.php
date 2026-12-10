<?php

namespace Beeralex\Api\Domain\Checkout\DTO;

use Beeralex\Api\Domain\Location\LocationDTO;
use Beeralex\Core\Http\Resources\Resource;

/**
 * @property int $id
 * @property string $title
 * @property string $address
 * @property string $phone
 * @property string $schedule
 * @property array $coordinates
 * 
 * DTO магазина для самовывоза
 */
class StoreDTO extends Resource
{
    public static function make(array $data): static
    {
        return new static([
            'id' => (int)($data['ID'] ?? 0),
            'title' => $data['TITLE'] ?? '',
            'address' => $data['ADDRESS'] ?? '',
            'phone' => $data['PHONE'] ?? '',
            'schedule' => $data['SCHEDULE'] ?? '',
            'coordinates' => LocationDTO::make($data['COORDINATES'] ?? []),
        ]);
    }
}
