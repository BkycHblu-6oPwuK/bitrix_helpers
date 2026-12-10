<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Service;

use Apiship\Exception\ResponseException;
use Beeralex\Apiship\Repository\OrderRepository;
use Beeralex\Apiship\Support\ClientFactory;
use Beeralex\Apiship\Contracts\OrderServiceContract;
use Beeralex\Apiship\Dto\CreateOrderDto;
use Beeralex\Apiship\Dto\OrderResultDto;
use Beeralex\Apiship\Exception\ApiShipException;
use Beeralex\Apiship\Exception\ApiShipValidationException;
use Beeralex\Apiship\Options;
use Beeralex\Apiship\Support\CalculatedTariffStore;
use Beeralex\Apiship\Support\CodResolver;
use Beeralex\Apiship\Support\Concerns\ConvertsUnits;
use Beeralex\Apiship\Support\Concerns\ReadsOrderProperties;
use Beeralex\Apiship\Support\OrderErrorMarker;
use Beeralex\Apiship\Support\OrderItemsMapper;
use Beeralex\Apiship\Support\OrderRequestBuilder;
use Beeralex\Apiship\Enum\DeliveryType;
use Beeralex\Apiship\Enum\PickupType;
use Beeralex\Apiship\Support\PhoneNormalizer;
use Beeralex\Apiship\Support\ProfileConfig;
use Beeralex\Apiship\Support\RecipientReader;
use Beeralex\Apiship\Support\ShipmentLinesReader;
use Beeralex\Apiship\Support\ShipmentLocator;
use Beeralex\Apiship\Support\ShipmentParcelBuilder;
use Bitrix\Main\Event;
use Bitrix\Sale\Order;
use Bitrix\Sale\Shipment;
use function Beeralex\Apiship\log;

class OrderService implements OrderServiceContract
{
    use ConvertsUnits;
    use ReadsOrderProperties;

    public function __construct(
        protected readonly ClientFactory $clientFactory,
        protected readonly Options $options,
        protected readonly OrderRepository $orderRepository,
        protected readonly OrderRequestBuilder $requestBuilder,
        protected readonly OrderItemsMapper $itemsMapper,
        protected readonly RecipientReader $recipientReader,
        protected readonly CalculatedTariffStore $tariffStore,
        protected readonly OrderErrorMarker $errorMarker,
    ) {}

    public function create(CreateOrderDto $dto): OrderResultDto
    {
        if ($this->options->isTest) {
            $data = $dto->toArray();
            $data['clientNumber'] = $this->options->testOrderPrefix . '-' . $dto->clientNumber;
            $dto = $dto::make($data);
        }

        $request = $this->requestBuilder->build($dto);
        $event = new Event('beeralex.apiship', 'onOrderBeforeCreated', [
            'REQUEST' => $request,
            'DTO' => $dto,
        ]);
        $event->send();

        try {
            $response = $this->clientFactory->getClient()->orders()->create($request);
        } catch (ResponseException $e) {
            $message = $this->responseErrorMessage($e);
            throw new ApiShipException($message, (int)$e->getCode(), $e);
        }

        $result = OrderResultDto::make([
            'orderId' => $response->getOrderId(),
            'created' => $response->getCreated(),
        ]);

        // связь заказ Bitrix <-> заказ ApiShip: от неё зависят идемпотентность и обработка вебхуков
        if ($dto->bitrixOrderId > 0) {
            $this->orderRepository->saveCreated($dto, $result, (string)$request->asJson());
        }

        return $result;
    }

    protected function responseErrorMessage(ResponseException $exception): string
    {
        $messages = [$exception->getErrorMessage() ?: $exception->getMessage()];

        foreach ((array)$exception->getErrors() as $error) {
            if (!is_array($error)) {
                continue;
            }
            $field = isset($error['field']) && is_string($error['field']) ? trim($error['field']) : '';
            $detail = isset($error['message']) && is_string($error['message']) ? trim($error['message']) : '';
            if ($detail !== '') {
                $messages[] = $field !== '' ? $field . ': ' . $detail : $detail;
            } elseif ($field !== '') {
                $messages[] = $field;
            }
        }

        foreach ([$exception->getErrorDescription(), $exception->getErrorMoreInfo()] as $detail) {
            if (is_string($detail) && trim($detail) !== '') {
                $messages[] = trim($detail);
            }
        }

        return implode('; ', array_unique($messages));
    }

    public function cancel(int $apiShipOrderId): bool
    {
        try {
            $this->clientFactory->getClient()->orders()->cancel($apiShipOrderId);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }
        $this->orderRepository->markCancelled($apiShipOrderId);
        return true;
    }

    public function delete(int $apiShipOrderId): bool
    {
        try {
            $this->clientFactory->getClient()->orders()->delete($apiShipOrderId);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }
        $this->orderRepository->remove($apiShipOrderId);
        return true;
    }

    public function getInfo(int $apiShipOrderId): array
    {
        try {
            $response = $this->clientFactory->getClient()->orders()->getOrderInfo($apiShipOrderId);
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }

        return (array)json_decode((string)$response->getOriginJson(), true);
    }

    public function createForBitrixOrder(int $bitrixOrderId): OrderResultDto
    {
        $existingId = $this->orderRepository->getApiShipOrderId($bitrixOrderId);
        if ($existingId !== null && $existingId > 0) {
            return OrderResultDto::make(['orderId' => $existingId]);
        }

        $order = Order::load($bitrixOrderId)
            ?? throw new ApiShipValidationException("Заказ #{$bitrixOrderId} не найден");
        $shipment = ShipmentLocator::findApiShipShipment($order)
            ?? throw new ApiShipValidationException("В заказе #{$bitrixOrderId} нет доставки ApiShip");

        try {
            $result = $this->create($this->collectDto($order, $shipment));
        } catch (\Throwable $e) {
            // ошибку видно менеджеру в карточке и списке заказов, а не только в логе
            $this->errorMarker->mark($order, $e->getMessage());
            throw $e;
        }

        if ($result->orderId > 0) {
            $this->errorMarker->clear($order);
            $this->writeTrackingNumber($order, $shipment, $result->orderId);
        }

        return $result;
    }

    protected function collectDto(Order $order, Shipment $shipment): CreateOrderDto
    {
        $orderId = (int)$order->getId();
        $config = ProfileConfig::fromShipment($shipment);
        if ($config->providerKey === '') {
            throw new ApiShipValidationException("В доставке заказа #{$orderId} не выбрано подключение ApiShip");
        }

        // тариф: сохранённый при расчёте, иначе единственный из профиля
        $selected = $this->tariffStore->find($order, (int)$shipment->getDeliveryId());
        $tariffId = $selected['tariffId'] ?? (count($config->tariffIds) === 1 ? $config->tariffIds[0] : 0);
        if ($tariffId <= 0) {
            throw new ApiShipValidationException(
                "Не удалось определить тариф заказа #{$orderId}: расчёт его не сохранил, а в профиле выбрано не ровно одно значение"
            );
        }

        $lines = ShipmentLinesReader::read($shipment);
        if ($lines === []) {
            throw new ApiShipValidationException("В отгрузке заказа #{$orderId} нет товаров");
        }

        $parcel = ShipmentParcelBuilder::build($shipment, [
            'weight' => $this->options->defaultWeight,
            'width'  => $this->options->defaultWidth,
            'height' => $this->options->defaultHeight,
            'length' => $this->options->defaultLength,
        ], $lines);

        $codCost = CodResolver::sum($order);
        $items = $this->itemsMapper->map($lines, $codCost > 0);

        $pointOutId = (int)$this->propertyValue(
            $order->getPropertyCollection(),
            $this->options->propPickupPointId
        );
        $deliveryType = ($selected['deliveryType'] ?? 0)
            ?: ($config->deliveryType ?: ($pointOutId > 0 ? DeliveryType::TO_POINT->value : DeliveryType::TO_DOOR->value));
        if ($deliveryType === DeliveryType::TO_POINT->value && $pointOutId <= 0) {
            throw new ApiShipValidationException("Для доставки до ПВЗ в заказе #{$orderId} не выбран пункт выдачи");
        }

        $pickupType = $config->resolvedPickupType();

        return CreateOrderDto::make([
            'bitrixOrderId'     => $orderId,
            'clientNumber'      => (string)$order->getField('ACCOUNT_NUMBER') ?: (string)$orderId,
            'providerKey'       => $config->providerKey,
            'providerConnectId' => $config->connectId,
            'tariffId'          => $tariffId,
            'pickupType'        => $pickupType,
            'deliveryType'      => $deliveryType,
            'pointInId'         => $pickupType === PickupType::SELF_DELIVERY->value && $config->pointInId > 0 ? $config->pointInId : null,
            'pointOutId'        => $pointOutId > 0 ? $pointOutId : null,
            'description'       => (string)$order->getField('USER_DESCRIPTION'),
            'weight'            => $parcel['weight'],
            'length'            => $parcel['length'],
            'width'             => $parcel['width'],
            'height'            => $parcel['height'],
            'cost'              => $this->buildCost($shipment, $parcel['assessedCost'], $codCost),
            'sender'            => $this->sender(),
            'recipient'         => $this->recipientReader->read($order),
            'places'            => [[
                'placeNumber' => '1',
                'weight'      => $parcel['weight'],
                'length'      => $parcel['length'],
                'width'       => $parcel['width'],
                'height'      => $parcel['height'],
                'items'       => $items,
            ]],
        ]);
    }

    /** @return array<string,mixed> */
    protected function sender(): array
    {
        $sender = $this->options->sender;
        $sender['phone'] = PhoneNormalizer::normalize($sender['phone'] ?? null);

        return $sender;
    }

    /** @return array<string,mixed> */
    protected function buildCost(Shipment $shipment, float $assessedCost, float $codCost): array
    {
        $isCod = $codCost > 0;
        $vatId = $shipment->getDelivery()?->getVatId();

        return [
            'assessedCost'               => $assessedCost,
            'codCost'                    => $codCost,
            'deliveryCost'               => $isCod ? (float)$shipment->getPrice() : null,
            'deliveryCostVat'            => static::vatToPercent($vatId > 0 ? (float)$shipment->getVatRate() : null),
            'isDeliveryPayedByRecipient' => $isCod,
            'paymentMethod'              => $isCod ? 1 : null,
        ];
    }

    protected function writeTrackingNumber(Order $order, Shipment $shipment, int $apiShipOrderId): void
    {
        try {
            $shipment->setField('TRACKING_NUMBER', (string)$apiShipOrderId);
            $order->save();
        } catch (\Throwable $e) {
            log('ApiShip: не удалось записать TRACKING_NUMBER: ' . $e->getMessage());
        }
    }
}
