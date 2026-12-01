<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

use Beeralex\Api\Domain\Checkout\CheckoutDTOBuilder;
use Beeralex\Api\Domain\Checkout\DeliveriesBuilder;
use Beeralex\Api\Domain\Checkout\Exception\CheckoutResponseSent;
use Beeralex\Api\Domain\Checkout\PaymentsBuilder;
use Beeralex\Api\Domain\Checkout\PersonTypeBuilder;
use Bitrix\Main\Security\Sign\Signer;
use Bitrix\Sale\Order;

/**
 * Сборка JS_DATA для API: фабрики билдеров, создание заказа с запоминанием доставок и ответ «заказ целиком».
 *
 * В компоненте остаётся только prepareResultArray():
 *
 *     $builder = $this->checkoutDtoBuilder();
 *     // свои билдеры подставляются здесь: $builder->setPaymentsBuilder(new MyPaymentsBuilder(...));
 *     $this->arResult['JS_DATA'] = $builder->build();
 *
 * Действия других трейтов (корзина, купон, локация) заканчиваются {@see respondWithOrder()}: клиент получает
 * пересчитанный заказ, а не только факт изменения.
 *
 * Требует {@see ApiCheckout}.
 *
 * @property array $arResult
 * @property array $arUserResult
 * @property array $arParams
 * @property array $arDeliveryServiceAll
 * @property array $arActivePaySystems
 * @property array $arPaySystemServiceAll
 * @property bool $isOrderConfirmed
 */
trait ProvidesCheckoutBuilders
{
    protected ?DeliveriesBuilder $deliveriesBuilder = null;

    /** Билдер DTO оформления с настройками по умолчанию: заказ, оплаты, доставки, тип плательщика, подпись. */
    protected function checkoutDtoBuilder(): CheckoutDTOBuilder
    {
        return (new CheckoutDTOBuilder())
            ->setOrder($this->order)
            ->setPaymentsBuilder($this->getPaymentsBuilder($this->order))
            ->setDeliveriesBuilder($this->deliveriesBuilder ?? $this->getDeliveriesBuilder($this->order))
            ->setPersonTypeBuilder($this->getPersonTypeBuilder())
            ->setRules($this->getRequestedRules())
            ->setProfileId((int)($this->arUserResult['PROFILE_ID'] ?? 0))
            ->setSignedParameters($this->signCheckoutParameters())
            ->setSiteId($this->order->getSiteId());
    }

    /**
     * Подпись параметров нужна клиенту для запросов к ajax.php компонента (signedParamsString).
     */
    protected function signCheckoutParameters(): string
    {
        return (new Signer())->sign(base64_encode(serialize($this->arParams)), 'sale.order.ajax');
    }

    /**
     * @param int $userId ID пользователя, для которого создаётся заказ
     */
    protected function createOrder($userId)
    {
        $order = parent::createOrder($userId);

        if ($this->isOrderConfirmed) {
            if ($shipment = $this->getCurrentShipment($order)) {
                $this->arResult['DELIVERY'][$shipment->getDeliveryId()] = [
                    'ID'      => $shipment->getDeliveryId(),
                    'CHECKED' => true,
                    'PRICE'   => $order->getDeliveryPrice(),
                ];
            }
        }
        $this->deliveriesBuilder = $this->getDeliveriesBuilder($order);

        return $order;
    }

    /**
     * Пересоздаёт заказ из текущей корзины и пользовательского ввода и отвечает его JS_DATA.
     *
     * В ответ (data.page) попадают checkout и, если они есть, blockErrors и blockWarnings — сообщения штатного
     * компонента по блокам (REGION, DELIVERY, PAY_SYSTEM, ...), чтобы клиент показал их рядом с пересчитанным заказом.
     *
     * @param array $extra дополнительные ключи ответа рядом с checkout
     */
    protected function respondWithOrder(array $extra = []): never
    {
        global $USER;

        $this->order = $this->createOrder($USER->GetID() ? $USER->GetID() : \CSaleUser::GetAnonymousUserID());
        $this->prepareResultArray();

        $messages = array_filter([
            'blockErrors'   => $this->arResult['ERROR_SORTED'] ?? [],
            'blockWarnings' => $this->arResult['WARNING'] ?? [],
        ]);

        $this->showAjaxAnswer(['order' => $this->arResult['JS_DATA']] + $messages + $extra);

        throw new CheckoutResponseSent();
    }

    protected function refreshOrderAjaxAction()
    {
        $this->respondWithOrder();
    }

    protected function getDeliveriesBuilder(Order $order): DeliveriesBuilder
    {
        $deliveries = collect($this->arResult['DELIVERY'] ?? [])
            ->map(function ($delivery, $deliveryId) {
                $delivery['ID'] = $deliveryId;

                return $delivery;
            });

        return new DeliveriesBuilder($deliveries, $this->arDeliveryServiceAll ?? [], $order);
    }

    protected function getPaymentsBuilder(Order $order): PaymentsBuilder
    {
        $paySystemList = ($this->arParams['DELIVERY_TO_PAYSYSTEM'] ?? '') === 'p2d'
            ? $this->arActivePaySystems
            : $this->arPaySystemServiceAll;
        $selectedPayment = $this->getExternalPayment($order);
        $paymentId = $selectedPayment ? $selectedPayment->getPaymentSystemId() : 0;

        return new PaymentsBuilder($paySystemList, $paymentId);
    }

    protected function getPersonTypeBuilder(): PersonTypeBuilder
    {
        return new PersonTypeBuilder(
            $this->arResult['PERSON_TYPE'],
            $this->order->getPersonTypeId() ?? 0
        );
    }

    protected function getRequestedRules(): bool
    {
        return $this->request->get('rules') === 'true';
    }
}
