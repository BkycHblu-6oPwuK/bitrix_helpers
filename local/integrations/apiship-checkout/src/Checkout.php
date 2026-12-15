<?php

declare(strict_types=1);

namespace Beeralex\Integration\ApiShipCheckout;

use Beeralex\Apiship\Contracts\PointServiceContract;
use Beeralex\Apiship\Delivery\ApiShipProfile;
use Beeralex\Apiship\Dto\PointDto;
use Beeralex\Apiship\Exception\ApiShipException;
use Beeralex\Apiship\Options;
use Beeralex\Apiship\Support\ProfileConfig;
use Beeralex\Core\Service\LocationService;
use Bitrix\Main\HttpRequest;
use Bitrix\Main\Page\Asset;
use Bitrix\Sale\Delivery\Services\Manager;
use Bitrix\Sale\Internals\OrderPropsTable;
use Bitrix\Sale\Order;
use GuzzleHttp\Exception\GuzzleException;

final class Checkout
{
    private array $points = [];

    public function __construct(
        private readonly Options $options,
        private readonly PointServiceContract $pointService,
        private readonly LocationService $locations,
    ) {}

    public function onProperties(array &$user, HttpRequest $request, array &$params, array &$result): void
    {
        if (($params['APISHIP_CHECKOUT'] ?? 'Y') === 'N') {
            return;
        }

        $properties = OrderPropsTable::getList([
            'filter' => ['=PERSON_TYPE_ID' => (int)$user['PERSON_TYPE_ID'], '=ACTIVE' => 'Y'],
            'cache' => ['ttl' => 3600],
        ])->fetchAll();

        $values =& $user['ORDER_PROP'];
        $cityProperty = $this->findProperty($properties, $this->options->propCity);
        foreach ($properties as $property) {
            if ($property['IS_LOCATION'] !== 'Y') {
                continue;
            }
            $locationCode = $this->scalar($values[$property['ID']] ?? '');
            if ($locationCode !== '' && $this->isStringProperty($cityProperty)) {
                $city = $this->locations->getNearestCityByLocationCode($locationCode, 3600);
                $name = (string)($city['LOCATION_NAME_NAME'] ?? '');
                if ($name === '' || $name !== $this->scalar($values[$cityProperty['ID']] ?? '')) {
                    $guidProperty = $this->findProperty($properties, $this->options->propCityGuid);
                    if ($this->isStringProperty($guidProperty)) {
                        $values[$guidProperty['ID']] = '';
                    }
                }
                if ($name !== '') {
                    $values[$cityProperty['ID']] = $name;
                }
            }
            break;
        }

        $result['APISHIP_CHECKOUT'] = $this->prepare(
            (int)($user['DELIVERY_ID'] ?? 0), $properties, $values
        );
    }

    public function onCreated(
        Order $order,
        array &$user,
        HttpRequest $request,
        array &$params,
        array &$result,
    ): void {
        if (($params['APISHIP_CHECKOUT'] ?? 'Y') === 'N') {
            return;
        }

        $properties = [];
        $values = [];
        foreach ($order->getPropertyCollection() as $property) {
            $properties[] = $property->getProperty();
            $values[$property->getPropertyId()] = $property->getValue();
        }
        $deliveryId = 0;
        foreach ($order->getShipmentCollection() as $shipment) {
            if (!$shipment->isSystem()) {
                $deliveryId = $shipment->getDeliveryId();
                break;
            }
        }

        $previous = $result['APISHIP_CHECKOUT'] ?? [];
        $state = $this->prepare($deliveryId, $properties, $values);
        if (($previous['deliveryId'] ?? null) === $deliveryId && !empty($previous['error'])) {
            $state['error'] = $previous['error'];
        }
        $result['APISHIP_CHECKOUT'] = $state;
        foreach ($order->getPropertyCollection() as $property) {
            $propertyId = $property->getPropertyId();
            if ($property->getValue() === $values[$propertyId]) {
                continue;
            }
            $set = $property->setValue($values[$propertyId]);
            if (!$set->isSuccess()) {
                throw new \RuntimeException(implode('; ', $set->getErrorMessages()));
            }
            $user['ORDER_PROP'][$propertyId] = $property->getValue();
        }

        $action = $request->get($params['ACTION_VARIABLE'] ?? 'soa-action') ?? $request->get('action');
        if ($action === 'saveOrderAjax' && $state['active']) {
            $error = $state['error'];
            if ($error === '' && $state['required'] && $state['selected'] === null) {
                $error = 'Выберите пункт выдачи ApiShip.';
            }
            if ($error !== '') {
                $result['ERROR'][] = $error;
                $result['ERROR_SORTED']['DELIVERY'][] = $error;
            }
        }
    }

    public function onResult(
        Order $order,
        array &$user,
        HttpRequest $request,
        array &$params,
        array &$result,
    ): void {
        if (($params['APISHIP_CHECKOUT'] ?? 'Y') === 'N') {
            return;
        }

        $state = $result['APISHIP_CHECKOUT'] ?? null;
        if ($state === null) {
            return;
        }
        $result['JS_DATA']['APISHIP_CHECKOUT'] = $state;
        // The picker owns this input, including when the property is not marked UTIL.
        foreach ($result['JS_DATA']['ORDER_PROP']['properties'] ?? [] as $key => $property) {
            if ((int)$property['ID'] === $state['propertyId']) {
                unset($result['JS_DATA']['ORDER_PROP']['properties'][$key]);
            }
        }
        if (isset($result['JS_DATA']['ORDER_PROP']['properties'])) {
            $result['JS_DATA']['ORDER_PROP']['properties'] = array_values(
                $result['JS_DATA']['ORDER_PROP']['properties']
            );
        }

        \CJSCore::Init(['ajax']);
        Asset::getInstance()->addJs('/local/integrations/apiship-checkout/checkout.js');
        Asset::getInstance()->addCss('/local/integrations/apiship-checkout/checkout.css');
    }

    private function prepare(int $deliveryId, array $properties, array &$values): array
    {
        $pickup = $this->findProperty($properties, $this->options->propPickupPointId);
        $city = $this->findProperty($properties, $this->options->propCity);
        $guid = $this->findProperty($properties, $this->options->propCityGuid);
        $country = $this->findProperty($properties, $this->options->propCountryCode);
        $delivery = $deliveryId > 0 ? Manager::getObjectById($deliveryId) : null;
        $state = [
            'active' => $delivery instanceof ApiShipProfile,
            'deliveryId' => $deliveryId,
            'propertyId' => $this->isStringProperty($pickup) ? (int)$pickup['ID'] : 0,
            'required' => false,
            'filter' => [],
            'selected' => null,
            'error' => '',
        ];
        if (!$state['active']) {
            if ($state['propertyId'] > 0) {
                $values[$state['propertyId']] = '';
            }
            return $state;
        }

        $config = $delivery->getConfigValues();
        $profile = ProfileConfig::fromArray((array)($config['MAIN'] ?? []));
        if ($profile->deliveryType === 1) {
            $state['active'] = false;
            if ($state['propertyId'] > 0) {
                $values[$state['propertyId']] = '';
            }
            return $state;
        }

        $state['required'] = $profile->deliveryType === 2;
        $state['filter'] = [
            'providerKey' => $profile->providerKey,
            'city' => $this->scalar($values[$city['ID'] ?? 0] ?? ''),
            'countryCode' => $this->scalar($values[$country['ID'] ?? 0] ?? '') ?: 'RU',
            'availableOperation' => ['2', '3'],
        ];
        $cityGuid = $this->scalar($values[$guid['ID'] ?? 0] ?? '');
        if ($cityGuid !== '') {
            $state['filter']['cityGuid'] = $cityGuid;
        }
        if ($state['propertyId'] === 0) {
            $state['error'] = 'Создайте активное одиночное строковое свойство заказа '
                . $this->options->propPickupPointId . ' и укажите его код в настройках ApiShip.';
        } elseif ($profile->providerKey === '') {
            $state['error'] = 'В профиле доставки ApiShip не выбрана служба доставки.';
        } elseif ($cityGuid === '' && $state['filter']['city'] === '') {
            $state['error'] = 'Выберите город доставки. Проверьте строковое свойство '
                . $this->options->propCity . ' и местоположение заказа.';
        }

        $id = $this->scalar($values[$state['propertyId']] ?? '');
        if ($id === '' || $state['error'] !== '') {
            return $state;
        }
        if (!array_key_exists($id, $this->points)) {
            try {
                $this->points[$id] = $this->pointService->getPoint($id);
            } catch (ApiShipException | GuzzleException $e) {
                AddMessage2Log($e->getMessage(), 'apiship-checkout');
                $this->points[$id] = $e;
            }
        }
        $point = $this->points[$id];
        if ($point instanceof \Throwable) {
            $state['error'] = 'Не удалось проверить пункт выдачи ApiShip. Повторите попытку.';
            return $state;
        }
        if ($point === null || !$this->matches($point, $state['filter'])) {
            $values[$state['propertyId']] = '';
            $state['error'] = 'Пункт выдачи не соответствует городу или службе доставки. Выберите его заново.';
        } else {
            $address = $this->findProperty($properties, $this->options->propAddress);
            if ($this->isStringProperty($address)) {
                $values[$address['ID']] = $point->address;
            }
            $state['selected'] = [
                'id' => $point->id,
                'address' => $point->address,
                'name' => $point->name,
                'timetable' => $point->timetable,
                'lat' => $point->lat,
                'lng' => $point->lng,
            ];
        }
        return $state;
    }

    private function matches(PointDto $point, array $filter): bool
    {
        $same = static fn(string $a, string $b): bool => mb_strtolower(trim($a)) === mb_strtolower(trim($b));
        return $point->providerKey === $filter['providerKey']
            && in_array($point->availableOperation, ['2', '3'], true)
            && $same($point->countryCode, $filter['countryCode'])
            && ($filter['city'] === '' || $same($point->city, $filter['city']))
            && (!isset($filter['cityGuid']) || $same($point->cityGuid, $filter['cityGuid']));
    }

    private function findProperty(array $properties, string $code): ?array
    {
        foreach ($properties as $property) {
            if ($property['CODE'] === $code && ($property['ACTIVE'] ?? 'Y') === 'Y') {
                return $property;
            }
        }
        return null;
    }

    private function isStringProperty(?array $property): bool
    {
        return $property !== null && $property['TYPE'] === 'STRING' && $property['MULTIPLE'] !== 'Y';
    }

    private function scalar(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
