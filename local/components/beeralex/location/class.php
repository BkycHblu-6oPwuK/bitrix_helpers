<?php

use Beeralex\Catalog\Location\LocationSearchParams;
use Beeralex\Catalog\Location\Service\LocationSearchService;
use Bitrix\Main\Loader;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

/**
 * Поиск локаций: стандартные локации Bitrix или DaData, с необязательным резолвом в локацию Bitrix.
 *
 * Компонент только отдаёт данные в $arResult и возвращает их из executeComponent();
 * вывод (JSON, ApiResult, HTML) — дело шаблона. Для ajax на обычном сайте есть ajax.php.
 */
class BeeralexLocation extends \CBitrixComponent
{
    protected ?LocationSearchService $searchService = null;

    public function onPrepareComponentParams($arParams)
    {
        Loader::requireModule('beeralex.catalog');
        $arParams['CACHE_TIME'] = (int)($arParams['CACHE_TIME'] ?? 3600);

        return $arParams;
    }

    public function executeComponent()
    {
        $params = LocationSearchParams::fromArray($this->arParams);
        $data = $this->getSearchService()->safeSearch($params);

        $this->arResult = LocationSearchService::toResult($data) + ['QUERY' => $params->query];
        $this->includeComponentTemplate();

        return $this->arResult;
    }

    /** Для подмены в наследнике или тестах. */
    public function setSearchService(LocationSearchService $service): static
    {
        $this->searchService = $service;

        return $this;
    }

    protected function getSearchService(): LocationSearchService
    {
        return $this->searchService ??= service(LocationSearchService::class);
    }
}
