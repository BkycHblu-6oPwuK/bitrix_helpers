<?php

use Beeralex\Api\ApiResult;

$apiResult = \service(ApiResult::class);
$apiResult->addPageData($arResult['JS_DATA'], 'checkout');

// сообщения штатного компонента по блокам (REGION, DELIVERY, PAY_SYSTEM, ...)
if (!empty($arResult['ERROR_SORTED'])) {
    $apiResult->addPageData($arResult['ERROR_SORTED'], 'blockErrors');
}
if (!empty($arResult['WARNING'])) {
    $apiResult->addPageData($arResult['WARNING'], 'blockWarnings');
}
