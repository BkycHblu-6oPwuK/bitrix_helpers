<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Contracts;

use Beeralex\Apiship\Dto\CreateOrderDto;
use Beeralex\Apiship\Dto\OrderResultDto;

interface OrderServiceContract
{
    /**
     * Создать заказ в ApiShip (асинхронно, orders).
     * При bitrixOrderId > 0 сохраняет попытку до POST и не повторяет неопределённую отправку.
     */
    public function create(CreateOrderDto $dto): OrderResultDto;

    /** Отменить заказ. */
    public function cancel(string $apiShipOrderId): bool;

    /** Удалить заказ. */
    public function delete(string $apiShipOrderId): bool;

    /** Получить информацию о заказе. */
    public function getInfo(string $apiShipOrderId): array;

    /**
     * Создать (или получить существующий) заказ ApiShip для заказа Bitrix
     * и сохранить связь в beeralex_apiship_order.
     */
    public function createForBitrixOrder(int $bitrixOrderId): OrderResultDto;
}
