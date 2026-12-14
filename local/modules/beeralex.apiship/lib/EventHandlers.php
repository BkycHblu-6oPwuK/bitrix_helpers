<?php

declare(strict_types=1);

namespace Beeralex\Apiship;

use Beeralex\Apiship\Contracts\OrderServiceContract;
use Beeralex\Apiship\Support\CalculatedTariffStore;
use Beeralex\Apiship\Support\OrderPropertyInstaller;
use Beeralex\Apiship\Support\ShipmentLocator;
use Bitrix\Main\Application;
use Bitrix\Main\Event;
use Bitrix\Sale\Order;
use function Beeralex\Apiship\log;

class EventHandlers
{
    /** @var array<int,true> Заказы, для которых отправка уже запланирована в этом хите. */
    protected static array $scheduled = [];

    /**
     * Заказ сохранён: если он сейчас в статусе «отправлять в ApiShip» и у него доставка ApiShip,
     * планируем создание заказа в ApiShip.
     */
    public static function onSaleOrderSaved(Event $event): void
    {
        $options = \service(Options::class);
        if ($options->sendOnStatusId === '') {
            return;
        }

        $order = $event->getParameter('ENTITY');
        if (!$order instanceof Order) {
            return;
        }

        $orderId = (int)$order->getId();
        if ($orderId <= 0 || isset(static::$scheduled[$orderId])) {
            return;
        }

        if ((string)$order->getField('STATUS_ID') !== $options->sendOnStatusId) {
            return;
        }

        // заказы без доставки ApiShip — это норма, не ошибка
        if (ShipmentLocator::findApiShipShipment($order) === null) {
            return;
        }

        static::$scheduled[$orderId] = true;
        static::runAfterSave($orderId);
    }

    public static function onSaleOrderBeforeSaved(Event $event): void
    {
        $order = $event->getParameter('ENTITY');
        if (!$order instanceof Order) {
            return;
        }

        if (ShipmentLocator::findApiShipShipment($order) === null) {
            \service(CalculatedTariffStore::class)->save($order, 0, null);
            return;
        }
    }

    /**
     * Создание заказа — HTTP-запрос к ApiShip и повторное сохранение заказа (TRACKING_NUMBER).
     * Делаем это не внутри сохранения заказа, а после его завершения: в фоновой задаче
     * (после отправки ответа клиенту), а если фоновых задач нет — сразу.
     */
    protected static function runAfterSave(int $orderId): void
    {
        Application::getInstance()->addBackgroundJob([static::class, 'send'], [$orderId]);
    }

    public static function send(int $orderId): void
    {
        try {
            \service(OrderServiceContract::class)->createForBitrixOrder($orderId);
        } catch (\Throwable $e) {
            log("ApiShip: не удалось отправить заказ #{$orderId}: {$e->getMessage()}");
        }
    }

    /** Новый тип плательщика: создаём ему служебное свойство с рассчитанным тарифом. */
    public static function onPersonTypeAdd(mixed $id, mixed $fields = []): void
    {
        try {
            OrderPropertyInstaller::ensure((int)$id);
        } catch (\Throwable $e) {
            log("ApiShip: не удалось создать свойство заказа для типа плательщика #{$id}: {$e->getMessage()}");
        }
    }
}
