<?php

namespace Beeralex\Api\V1\Controllers;

use Beeralex\Api\ApiProcessResultTrait;
use Beeralex\Api\ApiResult;
use Beeralex\Core\Service\FileService;
use Bitrix\Main\Engine\Controller;

class LocationController extends Controller
{
    use ApiProcessResultTrait;

    public function configureActions()
    {
        return [
            'search' => [
                'prefilters' => [],
            ],
        ];
    }

    /**
     * Поиск локаций по строке. Провайдер и остальные настройки задаются в /include/v1/location/index.php,
     * клиент управляет только запросом.
     */
    public function searchAction(string $query = '')
    {
        return $this->process(function () use ($query) {
            $result = service(ApiResult::class);
            service(FileService::class)->includeFile('v1.location.index', [
                'query' => $query,
            ]);

            return $result;
        });
    }
}
