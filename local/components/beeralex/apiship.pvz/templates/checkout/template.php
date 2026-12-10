<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Beeralex\Api\Domain\Checkout\DTO\PickPointDTO;
use Beeralex\Apiship\Dto\PointDto;
use Bitrix\Main\Loader;
use Bitrix\Main\Web\Json;

Loader::requireModule('beeralex.api');

$points = [];

/** @var PointDto $point */
foreach ($arResult['POINTS'] ?? [] as $point) {
    $lat = $point->lat;
    $lng = $point->lng;

    if (!$lat || !$lng) {
        continue;
    }

    $metro = $point->metro;
    $metroName = is_array($metro) && !empty($metro) ? (string)($metro[0]['name'] ?? '') : '';

    $points[] = PickPointDTO::make([
        'id'             => (string)$point->id,
        'city'           => (string)$point->city,
        'name'           => (string)$point->name,
        'location'       => ['latitude' => $lat, 'longitude' => $lng],
        'fitting'        => (bool)$point->fittingRoom,
        'cash'           => (bool)$point->paymentCash,
        'metro'          => $metroName,
        'address'        => (string)$point->address,
        'postIndex'      => (string)$point->postIndex,
        'addressComment' => '',
        'station'        => '',
        'phone'          => (string)$point->phone,
        'schedule'       => (string)$point->timetable,
        'weight'         => ['min' => 0, 'max' => 0],
    ]);
}

echo Json::encode(array_values($points));
