<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Enum;

/** Типы вебхуков ApiShip (https://docs.apiship.ru/docs/api/webhooks/). */
enum WebhookEventType: string
{
    case ORDER_STATUS                 = 'ORDER_STATUS';
    case ORDER_NUMBER_UPDATE          = 'ORDER_NUMBER_UPDATE';
    case PLANNED_DELIVERY_DATE_UPDATE = 'PLANNED_DELIVERY_DATE_UPDATE';

    public function label(): string
    {
        return match ($this) {
            self::ORDER_STATUS                 => 'Обновление статуса заказа',
            self::ORDER_NUMBER_UPDATE          => 'Обновление номера заказа',
            self::PLANNED_DELIVERY_DATE_UPDATE => 'Обновление плановой даты доставки',
        };
    }
}
