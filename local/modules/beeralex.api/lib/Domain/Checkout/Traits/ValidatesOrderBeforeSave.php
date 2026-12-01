<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

/**
 * Проверки перед сохранением заказа: выбрана доставка из запроса и есть оплата.
 * Ошибка уходит в ApiResult, сохранение не выполняется.
 *
 * Требует {@see ApiCheckout}.
 */
trait ValidatesOrderBeforeSave
{
    protected function saveOrder($saveToSession = false)
    {
        $this->assertOrderCanBeSaved();

        parent::saveOrder($saveToSession);
    }

    protected function assertOrderCanBeSaved(): void
    {
        $shipments = $this->order->getShipmentCollection()->getNotSystemItems();
        $shipment = $shipments ? reset($shipments) : null;

        if ($shipment && (int)$shipment->getDeliveryId() !== $this->requestInt('DELIVERY_ID')) {
            $this->abortWithError('Выберите службу доставки', 'delivery');
        }

        if (count($this->order->getPaymentCollection()) === 0) {
            $this->abortWithError('Выберите систему оплаты', 'payment');
        }
    }
}
