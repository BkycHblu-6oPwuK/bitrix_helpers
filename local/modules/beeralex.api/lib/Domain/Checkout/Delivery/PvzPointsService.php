<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Delivery;

use Beeralex\Api\Domain\Location\LocationItemDTO;
use Beeralex\Api\Domain\Checkout\DTO\PickPointDTO;

/**
 * Хелпер получения точек выдачи для разных служб доставки.
 *
 * Добавление новой службы:
 *  1. Добавить case в match внутри getPoints()
 *  2. Создать компонент: local/components/beeralex/<component>/class.php
 *  3. Создать шаблон:    local/components/beeralex/<component>/templates/checkout/template.php
 *  4. Шаблон должен echo json_encode(PickPointDTO[]) без exit()
 */
class PvzPointsService
{
    /**
     * Возвращает точки выдачи по коду службы доставки и коду Bitrix-локации.
     *
     * @param string $deliveryCode Код службы доставки
     * @param LocationItemDTO $location
     * @return PickPointDTO[]
     */
    public function getPoints(string $deliveryCode, LocationItemDTO $location, int $deliveryId = 0): array
    {
        $code = strtolower($deliveryCode);

        return match (true) {
            str_contains($code, 'apiship') => $this->collectViaBitrixComponent(
                'beeralex:apiship.pvz',
                'checkout',
                [
                    'LOCATION_CODE' => $location->code ?? '',
                    'LOCATION_GUID' => $location->guid ?? '',
                    'LOCATION_CITY' => $location->name,
                    'DELIVERY_ID'   => $deliveryId,
                ]
            ),
            str_contains($code, 'sdek') => $this->collectViaBitrixComponent(
                'beeralex:sdek.pvz',
                'checkout',
                ['LOCATION_CODE' => $location->code]
            ),
            default => [],
        };
    }

    /**
     * Универсальный сборщик данных через шаблон Bitrix-компонента.
     *
     * Шаблон должен выводить json_encode(PickPointDTO[]) без exit().
     *
     * @return PickPointDTO[]
     */
    private function collectViaBitrixComponent(
        string    $componentName,
        string    $templateName,
        array     $params,
        ?callable $beforeRender = null
    ): array {
        global $APPLICATION;

        if ($beforeRender) {
            $beforeRender();
        }

        $obLevel = ob_get_level();
        ob_start();

        try {
            $APPLICATION->IncludeComponent($componentName, $templateName, $params);
        } catch (\Throwable $e) {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
            return [];
        }

        // Сбрасываем все буферы, открытые компонентом поверх нашего
        while (ob_get_level() > $obLevel + 1) {
            ob_end_clean();
        }
        $output = ob_get_clean();

        if (empty($output)) {
            return [];
        }

        $decoded = json_decode($output, true);

        return is_array($decoded) ? $decoded : [];
    }
}
