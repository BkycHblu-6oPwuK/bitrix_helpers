<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Contracts;

use Beeralex\Apiship\Dto\StatusDto;

interface StatusServiceContract
{
    /** Получить текущий статус заказа ApiShip. */
    public function getStatus(string $apiShipOrderId): StatusDto;

    /**
     * Получить статусы по нескольким заказам.
     *
     * @param array<int,string|int> $apiShipOrderIds
     * @return StatusDto[]
     */
    public function getStatuses(array $apiShipOrderIds): array;
}
