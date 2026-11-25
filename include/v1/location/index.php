<?php
/**
 * @var string $query Строка поиска (из LocationController)
 */
global $APPLICATION;

$APPLICATION->IncludeComponent(
    "beeralex:location",
    ".default",
    [
        // bitrix — стандартные локации, dadata — ФИАС-GUID, координаты, индекс и др.
        "PROVIDER" => "dadata",
        "QUERY" => $query ?? '',
        "COUNT" => 10,
        "DADATA_FILTER" => "Y",
        "DADATA_FROM_BOUND" => "city",
        "DADATA_TO_BOUND" => "settlement",
        "DADATA_COUNTRY" => "RU",
        "CACHE_TIME" => 3600,
    ]
);
