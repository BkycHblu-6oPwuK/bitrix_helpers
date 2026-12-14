<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Service;

use Apiship\Entity\Response\StatusResponse;
use Apiship\Exception\ResponseException;
use Beeralex\Apiship\Support\ApiShipOrderId;
use Beeralex\Apiship\Support\ClientFactory;
use Beeralex\Apiship\Contracts\StatusServiceContract;
use Beeralex\Apiship\Dto\StatusDto;
use Beeralex\Apiship\Exception\ApiShipException;
use Beeralex\Apiship\Exception\ApiShipValidationException;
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

    public function getStatus(string $apiShipOrderId): StatusDto
    {
        try {
            $response = $this->clientFactory->getClient()->orders()->getStatusByOrderId(rawurlencode($apiShipOrderId));
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }

        return $this->toDto($apiShipOrderId, $response);
    }

    /**
     * @param array<int,string|int> $apiShipOrderIds
     * @return StatusDto[]
     */
    public function getStatuses(array $apiShipOrderIds): array
    {
        $apiShipOrderIds = array_values(array_map(
            static function (mixed $id): string|int {
                if ((!is_string($id) && !is_int($id)) || ApiShipOrderId::normalize($id) === '') {
                    throw new ApiShipValidationException('Некорректный ID заказа ApiShip в списке статусов');
                }
                return is_int($id) ? $id : trim($id);
            },
            $apiShipOrderIds
        ));

        try {
            $response = $this->clientFactory->getClient()->orders()->getStatuses($apiShipOrderIds);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }

        $result = [];
        foreach ($response->getSucceedOrders() ?? [] as $succeedOrder) {
            $status = $succeedOrder->getStatus();
            $orderInfo = $succeedOrder->getOrderInfo();
            $result[] = $this->toDto(ApiShipOrderId::normalize($orderInfo?->getOrderId()), $status);
        }

        return $result;
    }

    protected function toDto(string $apiShipOrderId, StatusResponse|OrderStatus $response): StatusDto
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
