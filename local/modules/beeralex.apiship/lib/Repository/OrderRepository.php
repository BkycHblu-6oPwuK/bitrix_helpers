<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Repository;

use Beeralex\Apiship\Dto\CreateOrderDto;
use Bitrix\Main\SystemException;
use Beeralex\Apiship\Dto\OrderResultDto;
use Beeralex\Apiship\Model\OrderTable;
use Beeralex\Apiship\Support\ApiShipOrderId;
use Beeralex\Apiship\Support\DateHelper;
use Beeralex\Core\Repository\Repository;

/**
 * Репозиторий связи заказ Bitrix <-> заказ ApiShip (таблица beeralex_apiship_order).
 */
class OrderRepository extends Repository
{
    public function __construct()
    {
        return parent::__construct(OrderTable::class);
    }

    /**
     * Создать (или обновить) связь и снимок запроса создания. Один заказ Bitrix — одна активная запись ApiShip.
     * @throws SystemException
     */
    public function saveCreated(CreateOrderDto $dto, OrderResultDto $result, string $requestJson): int
    {
        $fields = [
            'APISHIP_ORDER_ID'   => $result->orderId !== '' ? $result->orderId : null,
            'STATUS'            => $result->orderId !== '' ? 'active' : 'creating',
            'PROVIDER_KEY'       => $dto->providerKey,
            'TARIFF_ID'          => $dto->tariffId ?: null,
            'CLIENT_NUMBER'      => $dto->clientNumber,
            'PROVIDER_CONNECT_ID' => $dto->providerConnectId,
            'PICKUP_TYPE'        => $dto->pickupType,
            'DELIVERY_TYPE'      => $dto->deliveryType,
            'POINT_IN_ID'        => $dto->pointInId,
            'POINT_OUT_ID'       => $dto->pointOutId,
            'WEIGHT'             => $dto->weight,
            'ASSESSED_COST'      => $dto->cost->assessedCost,
            'COD_COST'           => $dto->cost->codCost,
            'DELIVERY_COST'      => $dto->cost->deliveryCost,
            'PICKUP_DATE'        => DateHelper::toDate($dto->pickupDate),
            'DELIVERY_DATE'      => DateHelper::toDate($dto->deliveryDate),
            'APISHIP_CREATED_AT' => DateHelper::toDateTime($result->created),
            'REQUEST_JSON'       => $requestJson,
        ];

        $existing = $this->one(['=BITRIX_ORDER_ID' => $dto->bitrixOrderId], ['ID']);
        $id = $existing !== null ? (int)$existing['ID'] : null;
        if ($id !== null) {
            $this->update($id, $fields + ['UPDATED_AT' => new \Bitrix\Main\Type\DateTime()]);
            return $id;
        }

        $id = $this->add($fields + ['BITRIX_ORDER_ID' => $dto->bitrixOrderId]);
        return $id;
    }

    public function getApiShipOrderId(int $bitrixOrderId): ?string
    {
        $row = $this->query()->setSelect(['APISHIP_ORDER_ID'])->where('BITRIX_ORDER_ID', $bitrixOrderId)->exec()->fetch();
        $id = $row ? ApiShipOrderId::normalize((string)$row['APISHIP_ORDER_ID']) : '';
        return $id !== '' ? $id : null;
    }

    public function completeCreation(int $id, OrderResultDto $result): void
    {
        $fields = [
            'APISHIP_ORDER_ID' => $result->orderId,
            'STATUS' => 'active',
            'UPDATED_AT' => new \Bitrix\Main\Type\DateTime(),
        ];
        if ($result->created !== null) {
            $fields['APISHIP_CREATED_AT'] = DateHelper::toDateTime($result->created);
        }
        $this->update($id, $fields);
    }

    /**
     * Данные для карточки заказа в админке (без REQUEST_JSON — он тяжёлый и там не нужен).
     *
     * @return array<string,mixed>|null
     */
    public function findByBitrixOrderId(int $bitrixOrderId): ?array
    {
        $row = $this->getList([
            'select' => [
                'ID', 'BITRIX_ORDER_ID', 'APISHIP_ORDER_ID', 'PROVIDER_KEY', 'TARIFF_ID', 'PROVIDER_CONNECT_ID',
                'PICKUP_TYPE', 'DELIVERY_TYPE', 'POINT_IN_ID', 'POINT_OUT_ID', 'WEIGHT',
                'ASSESSED_COST', 'COD_COST', 'DELIVERY_COST', 'PICKUP_DATE', 'DELIVERY_DATE',
                'PROVIDER_NUMBER', 'CLIENT_NUMBER', 'BARCODE', 'ADDITIONAL_PROVIDER_NUMBER', 'RETURN_PROVIDER_NUMBER',
                'CHECK_URL', 'TRACKING_URL', 'STATUS_KEY', 'STATUS_NAME', 'STATUS_DATE',
                'PLANNED_DELIVERY_DATE', 'PLANNED_DELIVERY_TIME_START', 'PLANNED_DELIVERY_TIME_END',
                'PLANNED_DELIVERY_CHANGED', 'APISHIP_CREATED_AT', 'CREATED_AT', 'UPDATED_AT', 'STATUS',
            ],
            'filter' => ['=BITRIX_ORDER_ID' => $bitrixOrderId],
            'limit'  => 1,
        ])->fetch();

        return $row ?: null;
    }

    public function markCancelled(string $apiShipOrderId): void
    {
        $row = $this->one(['=APISHIP_ORDER_ID' => $apiShipOrderId], ['ID']);
        if ($row !== null) {
            $this->update((int)$row['ID'], ['STATUS' => 'cancelled', 'UPDATED_AT' => new \Bitrix\Main\Type\DateTime()]);
        }
    }

    public function remove(string $apiShipOrderId): void
    {
        $row = $this->one(['=APISHIP_ORDER_ID' => $apiShipOrderId], ['ID']);
        if ($row !== null) {
            OrderTable::delete((int)$row['ID']);
        }
    }

    /**
     * Обратный поиск: по ID заказа ApiShip найти заказ Bitrix (нужен для обработки вебхуков).
     */
    public function getBitrixOrderId(string $apiShipOrderId): ?int
    {
        $row = $this->query()->setSelect(['BITRIX_ORDER_ID'])->where('APISHIP_ORDER_ID', $apiShipOrderId)->exec()->fetch();
        return $row ? (int)$row['BITRIX_ORDER_ID'] : null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findByApiShipOrderId(string $apiShipOrderId): ?array
    {
        return $this->one(['=APISHIP_ORDER_ID' => $apiShipOrderId]);
    }

    /**
     * Частичное обновление записи заказа данными из вебхука (только переданные непустые поля).
     *
     * Строку создаём только при отправке заказа (BITRIX_ORDER_ID обязателен), поэтому если
     * связи ещё нет — молча выходим (событие остаётся в webhook_log/status_log).
     *
     * Флаг PLANNED_DELIVERY_CHANGED выставляется в 'Y', когда пришла плановая дата, отличная
     * от уже сохранённой (первичное заполнение изменением не считаем).
     *
     * @param array<string,mixed> $fields сырые значения; STATUS_DATE/PLANNED_DELIVERY_DATE — строки.
     * Вызывается под блокировкой заказа в WebhookService.
     * @return bool true — датированный статус новее сохранённого
     * @throws SystemException
     */
    public function updateFromWebhook(string $apiShipOrderId, array $fields): bool
    {
        $row = $this->one(['=APISHIP_ORDER_ID' => $apiShipOrderId], ['ID', 'PLANNED_DELIVERY_DATE', 'STATUS_DATE']);
        if ($row === null) {
            return false;
        }

        $update = [];
        $statusAccepted = false;

        $stringColumns = [
            'PROVIDER_NUMBER', 'CLIENT_NUMBER', 'BARCODE', 'ADDITIONAL_PROVIDER_NUMBER',
            'RETURN_PROVIDER_NUMBER', 'CHECK_URL', 'TRACKING_URL', 'PROVIDER_KEY',
        ];
        foreach ($stringColumns as $column) {
            if (isset($fields[$column]) && $fields[$column] !== '') {
                $update[$column] = $fields[$column];
            }
        }

        // Равная дата не подтверждает, что статус новее.
        if (!empty($fields['STATUS_DATE']) && isset($fields['STATUS_KEY']) && $fields['STATUS_KEY'] !== '') {
            $newStatusDate = DateHelper::toDateTime((string)$fields['STATUS_DATE']);
            if ($newStatusDate !== null) {
                $existingDate = $row['STATUS_DATE'];
                $isNewer = !($existingDate instanceof \Bitrix\Main\Type\DateTime)
                    || $newStatusDate->getTimestamp() > $existingDate->getTimestamp();

                if ($isNewer) {
                    $statusAccepted = true;
                    $update['STATUS_DATE'] = $newStatusDate;
                    foreach (['STATUS_KEY', 'STATUS_NAME'] as $col) {
                        if (isset($fields[$col]) && $fields[$col] !== '') {
                            $update[$col] = $fields[$col];
                        }
                    }
                }
            }
        }

        foreach (['PLANNED_DELIVERY_TIME_START', 'PLANNED_DELIVERY_TIME_END'] as $col) {
            if (isset($fields[$col]) && $fields[$col] !== '') {
                $update[$col] = $fields[$col];
            }
        }

        if (!empty($fields['PLANNED_DELIVERY_DATE'])) {
            $newDate = DateHelper::toDate((string)$fields['PLANNED_DELIVERY_DATE']);
            if ($newDate !== null) {
                $update['PLANNED_DELIVERY_DATE'] = $newDate;

                $oldDate = $row['PLANNED_DELIVERY_DATE'] ?? null;
                $oldStr  = $oldDate instanceof \Bitrix\Main\Type\Date ? $oldDate->format('Y-m-d') : '';
                if ($oldStr !== '' && $oldStr !== $newDate->format('Y-m-d')) {
                    $update['PLANNED_DELIVERY_CHANGED'] = 'Y';
                }
            }
        }

        if ($update !== []) {
            $update['UPDATED_AT'] = new \Bitrix\Main\Type\DateTime();
            $this->update((int)$row['ID'], $update);
        }

        return $statusAccepted;
    }
}
