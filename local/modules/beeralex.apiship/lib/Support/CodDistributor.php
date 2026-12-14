<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

/**
 * Раскладывает сумму наложенного платежа по товарам и доставке так, чтобы выполнялось требование
 * ApiShip: cost.codCost = Σ items[].cost × quantity + cost.deliveryCost.
 *
 * Сумма к получению ограничивается стоимостью отгрузки (товары + доставка). Предоплаченная часть
 * сначала покрывает доставку, затем товары по порядку.
 */
class CodDistributor
{
    /**
     * @param array<int,array<string,mixed>> $items позиции OrderItemsMapper (cost — полная цена единицы)
     * @return array{items: array<int,array<string,mixed>>, deliveryCost: float, codCost: float}
     */
    public static function distribute(array $items, float $deliveryPrice, float $codAmount): array
    {
        $deliveryPrice = max(0.0, $deliveryPrice);
        $itemsTotal = 0.0;
        foreach ($items as $item) {
            $itemsTotal += (float)$item['cost'] * (int)$item['quantity'];
        }

        $cod = min(max(0.0, $codAmount), round($itemsTotal + $deliveryPrice, 2));
        if ($cod <= 0) {
            foreach ($items as &$item) {
                $item['cost'] = 0.0;
            }
            unset($item);

            return ['items' => $items, 'deliveryCost' => 0.0, 'codCost' => 0.0];
        }

        $prepaid = round($itemsTotal + $deliveryPrice - $cod, 2);

        $deliveryCost = round(max(0.0, $deliveryPrice - $prepaid), 2);
        $prepaid = max(0.0, round($prepaid - ($deliveryPrice - $deliveryCost), 2));

        $codCost = $deliveryCost;
        foreach ($items as &$item) {
            $quantity = (int)$item['quantity'];
            $lineTotal = (float)$item['cost'] * $quantity;
            $covered = min($prepaid, $lineTotal);
            $prepaid = round($prepaid - $covered, 2);

            // При частичной предоплате цена единицы округляется до копеек вниз, поэтому codCost
            // считается из итоговых значений и может быть меньше запрошенного на копейки.
            $item['cost'] = $quantity > 0 ? floor(($lineTotal - $covered) / $quantity * 100 + 1e-6) / 100 : 0.0;
            $codCost += $item['cost'] * $quantity;
        }
        unset($item);

        return ['items' => $items, 'deliveryCost' => $deliveryCost, 'codCost' => round($codCost, 2)];
    }
}
