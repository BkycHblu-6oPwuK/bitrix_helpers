<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Beeralex\Api\Domain\Checkout\DTO\PickPointDTO;
use Bitrix\Main\Loader;
use Bitrix\Main\Web\Json;

Loader::requireModule('beeralex.api');

$points = [];

foreach ($arResult['POINTS'] ?? [] as $pvzId => $pvz) {
    $lat = (float)($pvz['cY'] ?? 0);
    $lon = (float)($pvz['cX'] ?? 0);

    if (!$lat || !$lon) {
        continue;
    }

    $points[] = PickPointDTO::make([
        'id'             => $pvzId,
        'city'           => $arResult['CITY'] ?? '',
        'name'           => $pvz['Name']           ?? '',
        'location'       => ['latitude' => $lat, 'longitude' => $lon],
        'fitting'        => $pvz['Dressing']        ?? false,
        'cash'           => $pvz['Cash']            ?? false,
        'metro'          => '',
        'address'        => $pvz['Address']         ?? '',
        'addressComment' => '',
        'station'        => '',
        'phone'          => $pvz['Phone']           ?? '',
        'schedule'       => $pvz['WorkTime']        ?? '',
        'weight'         => ['min' => 0, 'max' => 0],
    ]);
}

echo Json::encode(array_values($points));
