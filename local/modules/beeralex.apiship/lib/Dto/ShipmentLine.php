<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Dto;

use Bitrix\Sale\BasketItemBase;

final class ShipmentLine
{
    /**
     * @param ?array{0:float,1:float,2:float} $dimensionsMm стороны в мм по убыванию
     */
    public function __construct(
        public readonly BasketItemBase $basketItem,
        public readonly float $quantity,
        public readonly float $price,
        public readonly float $weight,      // г, за единицу
        public readonly ?array $dimensionsMm,
    ) {}

    public function weightOrDefault(int $default): int
    {
        return $this->weight > 0 ? (int)ceil($this->weight) : $default;
    }

    /** @return array{0:float,1:float,2:float} длина, ширина и высота в мм */
    public function dimensionsOrDefault(array $defaults): array
    {
        return $this->dimensionsMm ?? [
            (float)$defaults['length'] * 10,
            (float)$defaults['width'] * 10,
            (float)$defaults['height'] * 10,
        ];
    }
}
