<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Repository;

use Beeralex\Apiship\Dto\WebhookEventDto;
use Beeralex\Apiship\Model\WebhookLogTable;
use Bitrix\Main\SystemException;
use Beeralex\Core\Repository\Repository;

/**
 * Репозиторий журнала входящих вебхуков (таблица beeralex_apiship_webhook_log).
 *
 * Реализует идемпотентность: EVENT_ID уникален на уровне БД (unique-поле в
 * WebhookLogTable), поэтому повторная вставка того же события завершится ошибкой —
 * это и есть признак дубликата.
 */
class WebhookLogRepository extends Repository
{
    public function __construct()
    {
        parent::__construct(WebhookLogTable::class);
    }

    /**
     * Регистрирует новое событие или повтор неудачной обработки.
     * Возвращает false только для уже обработанного события.
     * @throws SystemException
     */
    public function registerEvent(WebhookEventDto $event, string $rawBody): bool
    {
        $eventId = $this->resolveEventId($event, $rawBody);

        $existing = $this->one(['=EVENT_ID' => $eventId], ['ID', 'PROCESSED']);
        if ($existing !== null) {
            if ((int)$existing['PROCESSED'] === 1) {
                return false;
            }
            $this->update((int)$existing['ID'], ['PROCESSED' => 0, 'ERROR_MESSAGE' => null]);
            return true;
        }

        try {
            $result = $this->add([
                'EVENT_ID'         => $eventId,
                'EVENT_TYPE'       => $event->type,
                'APISHIP_ORDER_ID' => $event->orderId !== '' ? $event->orderId : null,
                'RAW_BODY'         => $rawBody,
                'PROCESSED'        => 0,
            ]);
        } catch (SystemException $e) {
            // Race condition: параллельный запрос уже вставил эту запись
            if (str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), 'duplicate')) {
                return false;
            }
            throw $e;
        }

        return $result > 0;
    }

    public function markProcessed(WebhookEventDto $event, string $rawBody): void
    {
        $eventId = $this->resolveEventId($event, $rawBody);
        $row = $this->one(['=EVENT_ID' => $eventId], ['ID']);
        if ($row !== null) {
            $this->update((int)$row['ID'], ['PROCESSED' => 1]);
        }
    }

    public function markFailed(WebhookEventDto $event, string $rawBody, string $error): void
    {
        $eventId = $this->resolveEventId($event, $rawBody);
        $row = $this->one(['=EVENT_ID' => $eventId], ['ID']);
        if ($row !== null) {
            $this->update((int)$row['ID'], ['PROCESSED' => 2, 'ERROR_MESSAGE' => mb_substr($error, 0, 4000)]);
        }
    }

    /**
     * Ключ ограничен размером EVENT_ID, в том числе для длинных строковых ID заказов.
     */
    protected function resolveEventId(WebhookEventDto $event, string $rawBody): string
    {
        $eventId = $event->eventId;
        if ($eventId !== '') {
            return strlen($eventId) <= 128 ? $eventId : 'id:' . hash('sha256', $eventId);
        }

        return 'body:' . hash('sha256', $rawBody);
    }

    /**
     * Журнал вебхуков по заказу ApiShip, новые сверху. RAW_BODY не выбирается: он большой.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getByApiShipOrderId(string $apiShipOrderId, int $limit = 50): array
    {
        return $this->getList([
            'select' => ['ID', 'EVENT_ID', 'EVENT_TYPE', 'PROCESSED', 'ERROR_MESSAGE', 'CREATED_AT'],
            'filter' => ['=APISHIP_ORDER_ID' => $apiShipOrderId],
            'order'  => ['ID' => 'DESC'],
            'limit'  => max(1, $limit),
        ])->fetchAll();
    }
}
