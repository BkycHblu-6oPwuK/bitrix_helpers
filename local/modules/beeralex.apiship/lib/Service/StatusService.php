<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Service;

use Apiship\Entity\Response\StatusResponse;
use Apiship\Exception\ResponseException;
use Beeralex\Apiship\Support\ClientFactory;
use Beeralex\Apiship\Contracts\StatusServiceContract;
use Beeralex\Apiship\Dto\StatusDto;
use Beeralex\Apiship\Exception\ApiShipException;
use Apiship\Entity\Response\Part\Order\OrderStatus;
/**
 * Статусы заказов ApiShip.
 *
 * До появления репозитория метод только сообщает "изменился ли статус" в рамках вызова.
 */
class StatusService implements StatusServiceContract
{
    public function __construct(
        protected readonly ClientFactory $clientFactory
    ) {}

    public function getStatus(int $apiShipOrderId): StatusDto
    {
        try {
            $response = $this->clientFactory->getClient()->orders()->getStatusByOrderId($apiShipOrderId);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }

        return $this->toDto($apiShipOrderId, $response);
    }

    /**
     * @param int[] $apiShipOrderIds
     * @return StatusDto[]
     */
    public function getStatuses(array $apiShipOrderIds): array
    {
        try {
            $response = $this->clientFactory->getClient()->orders()->getStatuses($apiShipOrderIds);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }

        $result = [];
        foreach ($response->getSucceedOrders() ?? [] as $succeedOrder) {
            $status = $succeedOrder->getStatus();
            $orderInfo = $succeedOrder->getOrderInfo();
            $result[] = $this->toDto($orderInfo?->getOrderId() ?? 0, $status);
        }

        return $result;
    }

    protected function toDto(int $apiShipOrderId, StatusResponse|OrderStatus $response): StatusDto
    {
        $status = $response instanceof StatusResponse ? $response->getStatus() : $response;

        return StatusDto::make([
            'orderId' => $apiShipOrderId,
            'key'     => $status?->getKey(),
            'name'    => $status?->getName(),
            'date'    => $status?->getCreated(),
        ]);
    }
}
