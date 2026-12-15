<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__, 4);
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';
require_once dirname(__DIR__) . '/src/Checkout.php';

set_exception_handler(static function (Throwable $error): never {
    fwrite(STDERR, (string)$error . PHP_EOL);
    exit(1);
});

use Beeralex\Apiship\Contracts\PointServiceContract;
use Beeralex\Apiship\Delivery\ApiShipProfile;
use Beeralex\Apiship\Dto\PointDto;
use Beeralex\Apiship\Exception\ApiShipException;
use Beeralex\Apiship\Options;
use Beeralex\Core\Service\LocationService;
use Beeralex\Integration\ApiShipCheckout\Checkout;
use Bitrix\Main\Context;
use Bitrix\Main\HttpRequest;
use Bitrix\Sale\Delivery\Services\Base;
use Bitrix\Sale\Delivery\Services\Manager;
use Bitrix\Sale\Internals\OrderPropsTable;
use Bitrix\Sale\Order;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$options = service(Options::class);
$pickup = OrderPropsTable::getList([
    'filter' => ['=CODE' => $options->propPickupPointId, '=ACTIVE' => 'Y'],
])->fetch();
$assert($pickup !== false, 'Create the configured pickup property before running these integration tests.');
$personTypeId = (int)$pickup['PERSON_TYPE_ID'];
$rows = OrderPropsTable::getList(['filter' => ['=PERSON_TYPE_ID' => $personTypeId]])->fetchAll();
$byCode = array_column($rows, null, 'CODE');
$assert(isset($byCode[$options->propCity]), 'Create the configured city property.');
$assert(isset($byCode[$options->propAddress]), 'Create the configured address property.');
$pickupId = (int)$pickup['ID'];
$cityId = (int)$byCode[$options->propCity]['ID'];
$addressId = (int)$byCode[$options->propAddress]['ID'];
$locationId = 0;
foreach ($rows as $row) {
    if ($row['IS_LOCATION'] === 'Y') {
        $locationId = (int)$row['ID'];
        break;
    }
}
$assert($locationId > 0, 'Create an order delivery location property.');
$deliveryRow = Manager::getList(['filter' => ['=CLASS_NAME' => '\\' . ApiShipProfile::class]])->fetch();
$assert($deliveryRow !== false, 'Create an ApiShip delivery profile before running these integration tests.');
$deliveryId = (int)$deliveryRow['ID'];
$delivery = Manager::getObjectById($deliveryId);

$pointService = new class implements PointServiceContract {
    public ?PointDto $point = null;
    public ?Throwable $failure = null;
    public int $calls = 0;

    public function getPoints(array $filter = [], int $limit = 50, int $offset = 0): array
    {
        throw new LogicException('Tests must not request the remote list.');
    }

    public function getPoint(string $id): ?PointDto
    {
        $this->calls++;
        if ($this->failure !== null) {
            throw $this->failure;
        }
        return $this->point;
    }

    public function setPickupPoint(int $bitrixOrderId, string $pointId): bool
    {
        throw new LogicException('Tests must not save an existing order.');
    }
};
$locations = new class extends LocationService {
    public bool $knownLocation = true;

    public function __construct() {}

    public function getNearestCityByLocationCode(string $locationCode, int $cacheTtl = 0): array
    {
        return $this->knownLocation ? ['LOCATION_NAME_NAME' => 'Москва'] : [];
    }
};
$pointData = [
    'id' => '12345', 'providerKey' => 'cdek', 'city' => 'Москва', 'countryCode' => 'RU',
    'availableOperation' => 3, 'address' => 'Тестовый адрес', 'name' => '<Тестовый ПВЗ>',
    'lat' => 55.75, 'lng' => 37.61,
];

$request = new HttpRequest(
    Context::getCurrent()->getServer(), [], ['action' => 'saveOrderAjax'], [], []
);
$params = ['APISHIP_CHECKOUT' => 'Y', 'ACTION_VARIABLE' => 'soa-action'];
$configProperty = new ReflectionProperty(Base::class, 'config');
$originalConfig = $delivery->getConfigValues();
$setType = static function (?int $type) use ($configProperty, $delivery): void {
    $configProperty->setValue($delivery, ['MAIN' => [
        'CONNECTION_KEY' => '1|cdek', 'DELIVERY_TYPE' => $type ?? '',
    ]]);
};

$run = static function (string $pointId, ?Options $testOptions = null) use (
    $options, $pointService, $locations, $deliveryId, $personTypeId, $pickupId, $cityId,
    $locationId, $addressId, $params, $request, $byCode
): array {
    $checkout = new Checkout($testOptions ?? $options, $pointService, $locations);
    $user = [
        'PERSON_TYPE_ID' => $personTypeId, 'DELIVERY_ID' => $deliveryId,
        'ORDER_PROP' => [
            $pickupId => $pointId, $cityId => 'Казань', $locationId => 'fixture-city-code',
            $addressId => 'Адрес покупателя',
        ],
    ];
    if (isset($byCode[$options->propCityGuid])) {
        $user['ORDER_PROP'][$byCode[$options->propCityGuid]['ID']] = 'old-city-guid';
    }
    $result = ['ERROR' => [], 'ERROR_SORTED' => []];
    $localParams = $params;
    $checkout->onProperties($user, $request, $localParams, $result);

    $order = Order::create(SITE_ID, null);
    $order->setPersonTypeId($personTypeId);
    $set = $order->getPropertyCollection()->setValuesFromPost(['PROPERTIES' => $user['ORDER_PROP']], []);
    if (!$set->isSuccess()) {
        throw new RuntimeException(implode('; ', $set->getErrorMessages()));
    }
    $shipment = $order->getShipmentCollection()->createItem();
    $shipment->setFieldNoDemand('DELIVERY_ID', $deliveryId);
    $checkout->onCreated($order, $user, $request, $localParams, $result);
    return [$result, $user, $order, $checkout];
};

try {
    $setType(2);
    $pointService->point = PointDto::make($pointData);
    [$result, $user, $order, $checkout] = $run('12345');
    $assert($result['ERROR'] === [], 'A valid pickup must allow saving.');
    $assert($user['ORDER_PROP'][$cityId] === 'Москва', 'The standard location must populate the configured city.');
    if (isset($byCode[$options->propCityGuid])) {
        $assert($user['ORDER_PROP'][$byCode[$options->propCityGuid]['ID']] === '', 'A stale city GUID must be cleared.');
    }
    $assert($pointService->calls === 1, 'The same point must only be looked up once per request.');
    $assert(
        $order->getPropertyCollection()->getItemByOrderPropertyId($pickupId)->getValue() === '12345',
        'The native order property collection must receive the selected pickup.'
    );
    $assert(
        $user['ORDER_PROP'][$addressId] === $pointData['address']
        && $order->getPropertyCollection()->getItemByOrderPropertyId($addressId)->getValue() === $pointData['address'],
        'A validated pickup address must populate the configured address property.'
    );
    $user['ORDER_PROP'][$addressId] = 'Изменённый вручную адрес';
    $order->getPropertyCollection()->getItemByOrderPropertyId($addressId)->setValue('Изменённый вручную адрес');
    $checkout->onCreated($order, $user, $request, $params, $result);
    $assert(
        $user['ORDER_PROP'][$addressId] === $pointData['address']
        && $order->getPropertyCollection()->getItemByOrderPropertyId($addressId)->getValue() === $pointData['address'],
        'The final order validation must restore the verified pickup address before saving.'
    );
    $result['JS_DATA']['ORDER_PROP']['properties'] = [['ID' => $pickupId], ['ID' => $cityId]];
    $checkout->onResult($order, $user, $request, $params, $result);
    $assert(
        $result['JS_DATA']['APISHIP_CHECKOUT']['selected']['lat'] === 55.75
        && $result['JS_DATA']['APISHIP_CHECKOUT']['selected']['lng'] === 37.61,
        'The selected pickup must retain coordinates when it is absent from the loaded list.'
    );
    $assert(
        array_column($result['JS_DATA']['ORDER_PROP']['properties'], 'ID') === [$cityId],
        'The picker must replace, not duplicate, the ordinary property input.'
    );
    echo "PASS: native order property, city sync, GUID reset, request memoization, JS metadata\n";

    $locations->knownLocation = false;
    [, $manualUser] = $run('');
    $assert($manualUser['ORDER_PROP'][$cityId] === 'Казань', 'A manually entered city must survive an unresolved location.');
    $locations->knownLocation = true;
    echo "PASS: manual city remains available for other locations\n";

    [$result] = $run('');
    $assert(!empty($result['ERROR_SORTED']['DELIVERY']), 'A pickup profile must reject saving without a pickup.');
    echo "PASS: missing mandatory pickup blocks saveOrderAjax\n";

    foreach ([
        'provider' => ['providerKey' => 'other'],
        'city' => ['city' => 'Казань'],
        'country' => ['countryCode' => 'BY'],
        'operation' => ['availableOperation' => 1],
    ] as $case => $override) {
        $pointService->point = PointDto::make(array_replace($pointData, $override));
        [$result, $user] = $run('12345');
        $assert($user['ORDER_PROP'][$pickupId] === '', $case . ': invalid pickup must be cleared.');
        $assert(!empty($result['ERROR_SORTED']['DELIVERY']), $case . ': invalid pickup must block saving.');
        $assert($user['ORDER_PROP'][$addressId] === 'Адрес покупателя', $case . ': invalid pickup must not replace the address.');
    }
    $pointService->point = null;
    [$result] = $run('12345');
    $assert(!empty($result['ERROR_SORTED']['DELIVERY']), 'An unknown pickup must block saving.');
    echo "PASS: invalid provider, city, country, operation and unknown pickup\n";

    $pointService->failure = new ApiShipException('Checkout test: unavailable point directory.');
    $pointService->calls = 0;
    [$result] = $run('12345');
    $assert(!empty($result['ERROR_SORTED']['DELIVERY']), 'A remote lookup failure must block saving.');
    $assert($pointService->calls === 1, 'A failed lookup must not be repeated in the same request.');
    $pointService->failure = null;
    echo "PASS: lookup failure is explicit and is not retried within the request\n";

    $setType(1);
    $pointService->calls = 0;
    [$result, $user] = $run('12345');
    $assert(!$result['APISHIP_CHECKOUT']['active'] && $user['ORDER_PROP'][$pickupId] === '', 'Courier must clear pickup.');
    $assert($pointService->calls === 0, 'Courier checkout must not request pickup details.');
    $assert($user['ORDER_PROP'][$addressId] === 'Адрес покупателя', 'Courier must preserve the entered address.');
    echo "PASS: courier clears pickup without a remote lookup\n";

    $setType(null);
    [$result] = $run('');
    $assert($result['ERROR'] === [] && !$result['APISHIP_CHECKOUT']['required'], 'All-types profile allows courier mode.');
    $pointService->point = PointDto::make($pointData);
    [$result] = $run('12345');
    $assert($result['ERROR'] === [] && $result['APISHIP_CHECKOUT']['selected']['id'] === '12345', 'All-types allows pickup mode.');
    echo "PASS: all-types profile supports courier and pickup\n";

    $missingOptions = (new ReflectionClass(Options::class))->newInstanceWithoutConstructor();
    foreach (['propCity', 'propCityGuid', 'propCountryCode', 'propAddress'] as $name) {
        (new ReflectionProperty(Options::class, $name))->setValue($missingOptions, $options->$name);
    }
    (new ReflectionProperty(Options::class, 'propPickupPointId'))->setValue($missingOptions, 'MISSING_PICKUP_TEST');
    [$result] = $run('', $missingOptions);
    $assert(!empty($result['ERROR_SORTED']['DELIVERY']), 'A missing configured property must block saving explicitly.');
    echo "PASS: missing configured pickup property is an explicit configuration error\n";
} finally {
    $configProperty->setValue($delivery, $originalConfig);
}

echo "All checkout integration tests passed. No orders were saved and no ApiShip requests were sent.\n";
