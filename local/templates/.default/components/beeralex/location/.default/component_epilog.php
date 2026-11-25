<?php

use Beeralex\Api\ApiResult;
use Bitrix\Main\Error;

$apiResult = service(ApiResult::class);

if (!empty($arResult['ERRORS'])) {
    foreach ($arResult['ERRORS'] as $error) {
        $apiResult->addError(new Error($error['MESSAGE'], $error['CODE']));
    }
    return;
}

$apiResult->setData($arResult['DTO']);
dd((array)$apiResult);