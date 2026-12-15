<?php

declare(strict_types=1);

use Beeralex\Apiship\Contracts\PointServiceContract;
use Beeralex\Apiship\Options;
use Beeralex\Core\Service\LocationService;
use Beeralex\Integration\ApiShipCheckout\Checkout;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;

if (!Loader::includeModule('beeralex.apiship') || !Loader::includeModule('sale')) {
    return;
}

require_once __DIR__ . '/src/Checkout.php';

$checkout = new Checkout(
    service(Options::class),
    service(PointServiceContract::class),
    service(LocationService::class),
);
$events = EventManager::getInstance();
$events->addEventHandlerCompatible('sale', 'OnSaleComponentOrderProperties', [$checkout, 'onProperties']);
$events->addEventHandlerCompatible('sale', 'OnSaleComponentOrderCreated', [$checkout, 'onCreated']);
$events->addEventHandlerCompatible('sale', 'OnSaleComponentOrderResultPrepared', [$checkout, 'onResult']);
