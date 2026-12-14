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
use Beeralex\Apiship\Support\ApiShipOrderId;
use Beeralex\Apiship\Support\CodDistributor;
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
use Bitrix\Main\Application;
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
        if ($dto->bitrixOrderId <= 0) {
            return $this->createLocked($dto);
        }

        $connection = Application::getConnection();
        $key = 'beeralex_apiship_order_' . $dto->bitrixOrderId;
        if (!$connection->lock($key, 30)) {
            throw new ApiShipException("Заказ #{$dto->bitrixOrderId} уже отправляется в ApiShip");
        }
        try {
            return $this->createLocked($dto);
        } finally {
            $connection->unlock($key);
        }
    }

    protected function createLocked(CreateOrderDto $dto): OrderResultDto
    {
        if ($dto->bitrixOrderId > 0) {
            $existing = $this->orderRepository->one(['=BITRIX_ORDER_ID' => $dto->bitrixOrderId]);
            if ($existing !== null) {
                if (!empty($existing['APISHIP_ORDER_ID'])) {
                    return OrderResultDto::make(['orderId' => $existing['APISHIP_ORDER_ID']]);
                }
                if ($existing['STATUS'] === 'creating') {
                    return $this->recoverCreation($existing);
                }
            }
        }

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

        $requestJson = (string)$request->asJson();
        $reservationId = $dto->bitrixOrderId > 0
            ? $this->orderRepository->saveCreated($dto, new OrderResultDto('', null), $requestJson)
            : null;

        try {
            $response = $this->clientFactory->getClient()->orders()->create($request);
        } catch (ResponseException $e) {
            if ($reservationId !== null && in_array((int)$e->getCode(), [400, 401, 403, 404, 422], true)) {
                $this->orderRepository->update($reservationId, ['STATUS' => 'rejected']);
            }
            $message = $this->responseErrorMessage($e);
            throw new ApiShipException($message, (int)$e->getCode(), $e);
        }

        $result = OrderResultDto::make([
            'orderId' => $response->getOrderId(),
            'created' => $response->getCreated(),
        ]);
        if ($result->orderId === '') {
            throw new ApiShipException('ApiShip не вернул ID заказа; повторная отправка заблокирована до сверки');
        }

        if ($dto->bitrixOrderId > 0) {
            $this->orderRepository->completeCreation($reservationId, $result);
        }

        return $result;
    }

    protected function recoverCreation(array $attempt): OrderResultDto
    {
        $message = "Результат отправки заказа #{$attempt['BITRIX_ORDER_ID']} в ApiShip не подтверждён. "
            . 'Повторное создание заблокировано: проверьте заказ в ЛК ApiShip.';
        $request = json_decode((string)$attempt['REQUEST_JSON'], true, 512, JSON_THROW_ON_ERROR);
        $clientNumber = (string)($request['order']['clientNumber'] ?? '');
        if ($clientNumber === '') {
            throw new ApiShipException($message . ' Не сохранён clientNumber для сверки.');
        }
        try {
            $response = $this->clientFactory->getClient()->orders()->getStatusByClientNumber($clientNumber);
        } catch (\Throwable $e) {
            throw new ApiShipException($message . ' Ошибка сверки: ' . $e->getMessage(), 0, $e);
        }
        $info = $response->getOrderInfo();
        $id = ApiShipOrderId::normalize($info?->getOrderId());
        if (
            $id === '' || $info->getClientNumber() !== $clientNumber
            || $info->getProviderKey() !== ($request['order']['providerKey'] ?? null)
        ) {
            throw new ApiShipException($message . ' Однозначное совпадение по clientNumber и службе не найдено.');
        }
        $result = OrderResultDto::make(['orderId' => $id]);
        $this->orderRepository->completeCreation((int)$attempt['ID'], $result);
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

    public function cancel(string $apiShipOrderId): bool
    {
        try {
            $this->clientFactory->getClient()->orders()->cancel(rawurlencode($apiShipOrderId));
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }
        $this->orderRepository->markCancelled($apiShipOrderId);
        return true;
    }

    public function delete(string $apiShipOrderId): bool
    {
        try {
            $this->clientFactory->getClient()->orders()->delete(rawurlencode($apiShipOrderId));
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }
        $this->orderRepository->remove($apiShipOrderId);
        return true;
    }

    public function getInfo(string $apiShipOrderId): array
    {
        try {
            $response = $this->clientFactory->getClient()->orders()->getOrderInfo(rawurlencode($apiShipOrderId));
        } catch (ResponseException $e) {
            throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
        }

        return (array)json_decode((string)$response->getOriginJson(), true);
    }

    public function createForBitrixOrder(int $bitrixOrderId): OrderResultDto
    {
        $connection = Application::getConnection();
        $lockName = 'beeralex_apiship_order_' . $bitrixOrderId;
        if (!$connection->lock($lockName, 30)) {
            throw new ApiShipException("Заказ #{$bitrixOrderId} уже отправляется в ApiShip, повторите позже");
        }

        try {
            return $this->createForBitrixOrderLocked($bitrixOrderId);
        } finally {
            $connection->unlock($lockName);
        }
    }

    protected function createForBitrixOrderLocked(int $bitrixOrderId): OrderResultDto
    {
        $existingId = $this->orderRepository->getApiShipOrderId($bitrixOrderId);
        if ($existingId !== null) {
            return OrderResultDto::make(['orderId' => $existingId]);
        }

        $order = Order::load($bitrixOrderId)
            ?? throw new ApiShipValidationException("Заказ #{$bitrixOrderId} не найден");
        $shipment = ShipmentLocator::findApiShipShipment($order)
            ?? throw new ApiShipValidationException("В заказе #{$bitrixOrderId} нет доставки ApiShip");

        try {
            $attempt = $this->orderRepository->one(['=BITRIX_ORDER_ID' => $bitrixOrderId]);
            $result = $attempt !== null && $attempt['STATUS'] === 'creating'
                ? $this->recoverCreation($attempt)
                : $this->create($this->collectDto($order, $shipment));
        } catch (\Throwable $e) {
            $this->errorMarker->mark($order, $e->getMessage());
            throw $e;
        }

        if ($result->orderId !== '') {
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

        $cod = CodDistributor::distribute(
            $this->itemsMapper->map($lines),
            (float)$shipment->getPrice(),
            CodResolver::sum($order, $config, $this->options->codPaySystemIds)
        );
        $items = $cod['items'];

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
            'cost'              => $this->buildCost($shipment, $this->sumAssessedCost($items), $cod['codCost'], $cod['deliveryCost']),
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

    /**
     * cost.assessedCost по спецификации совпадает с Σ items[].assessedCost × quantity.
     *
     * @param array<int,array<string,mixed>> $items
     */
    protected function sumAssessedCost(array $items): float
    {
        $sum = 0.0;
        foreach ($items as $item) {
            $sum += (float)$item['assessedCost'] * (int)$item['quantity'];
        }

        return round($sum, 2);
    }

    /** @return array<string,mixed> */
    protected function buildCost(Shipment $shipment, float $assessedCost, float $codCost, float $deliveryCost): array
    {
        $isCod = $codCost > 0;
        $vatId = $shipment->getDelivery()?->getVatId();

        return [
            'assessedCost'               => $assessedCost,
            'codCost'                    => $codCost,
            'deliveryCost'               => $isCod ? $deliveryCost : null,
            'deliveryCostVat'            => static::vatToPercent($vatId > 0 ? (float)$shipment->getVatRate() : null),
            'isDeliveryPayedByRecipient' => $isCod,
            'paymentMethod'              => $isCod ? 1 : null,
        ];
    }

    protected function writeTrackingNumber(Order $order, Shipment $shipment, string $apiShipOrderId): void
    {
        try {
            $shipment->setField('TRACKING_NUMBER', $apiShipOrderId);
            $order->save();
        } catch (\Throwable $e) {
            log('ApiShip: не удалось записать TRACKING_NUMBER: ' . $e->getMessage());
        }
    }
}
