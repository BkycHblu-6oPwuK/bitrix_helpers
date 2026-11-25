<?php

use Beeralex\Api\Domain\Location\LocationSearchDTO;

$arResult['DTO'] = LocationSearchDTO::make($arResult);

$this->getComponent()->setResultCacheKeys(['DTO']);
