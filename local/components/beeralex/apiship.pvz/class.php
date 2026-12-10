<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Beeralex\Apiship\Contracts\PointServiceContract;
use Beeralex\Core\Service\LocationService;
use Bitrix\Main\Loader;
use Bitrix\Sale\Delivery\Services\Manager;

class BeeralexApishipPvz extends \CBitrixComponent
{
    public function onPrepareComponentParams($arParams) 
    {
        $arParams['LOCATION_GUID'] = trim((string)($arParams['LOCATION_GUID'] ?? ''));
        $arParams['LOCATION_CITY'] = trim((string)($arParams['LOCATION_CITY'] ?? ''));
        $arParams['LOCATION_CODE'] = trim((string)($arParams['LOCATION_CODE'] ?? ''));
        $arParams['DELIVERY_ID'] = (int)($arParams['DELIVERY_ID'] ?? 0);
        return $arParams;
    }

    public function executeComponent(): void
    {
        if (!Loader::includeModule('beeralex.apiship')) {
            $this->arResult = ['POINTS' => [], 'CITY' => ''];
            $this->includeComponentTemplate();
            return;
        }

        $locationGuid = $this->arParams['LOCATION_GUID'];
        $locationCity = $this->arParams['LOCATION_CITY'];
        $locationCode = $this->arParams['LOCATION_CODE'];

        if (!$locationCity && $locationCode) {
            $locationCity = $this->resolveCityName($locationCode);
        }

        if (!$locationGuid && !$locationCity) {
            $this->arResult = ['POINTS' => [], 'CITY' => ''];
            $this->includeComponentTemplate();
            return;
        }

        $filter = $locationGuid ? ['cityGuid' => $locationGuid] : ['city' => $locationCity];

        $providerKey = $this->resolveProviderKey($this->arParams['DELIVERY_ID']);
        if ($providerKey !== '') {
            $filter['providerKey'] = $providerKey;
        }

        try {
            $result = \service(PointServiceContract::class)->getPoints($filter, 99999);
            $points = $result['items'] ?? [];
        } catch (\Throwable) {
            $points = [];
        }

        $this->arResult = [
            'POINTS' => $points,
            'CITY'   => $locationCity,
        ];

        $this->includeComponentTemplate();
    }

    /**
     * Поднимается по дереву Bitrix-локации до ближайшего города и возвращает его название.
     */
    private function resolveCityName(string $locationCode): string
    {
        $locationService = \service(LocationService::class);
        $city = $locationService->getNearestCityByLocationCode($locationCode);
        return $city['LOCATION_NAME_NAME'] ?? '';
    }

    /** Читает providerKey из конфига профиля доставки (формат CONNECTION_KEY = "id|providerKey"). */
    private function resolveProviderKey(int $deliveryId): string
    {
        if ($deliveryId <= 0) {
            return '';
        }
        $service = Manager::getObjectById($deliveryId);
        if ($service === null) {
            return '';
        }
        $config = $service->getConfigValues()['MAIN'] ?? [];
        $key = (string)($config['CONNECTION_KEY'] ?? '');
        if ($key !== '' && str_contains($key, '|')) {
            return explode('|', $key, 2)[1];
        }
        return (string)($config['PROVIDER_KEY'] ?? '');
    }
}
