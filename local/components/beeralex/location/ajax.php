<?php

use Beeralex\Catalog\Location\LocationSearchParams;
use Beeralex\Catalog\Location\Service\LocationSearchService;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Error;
use Bitrix\Main\Loader;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

/**
 * Ajax-поиск локаций для обычного сайта.
 *
 * BX.ajax.runComponentAction('beeralex:location', 'search', {
 *     mode: 'ajax',
 *     data: {query: 'мыти', provider: 'dadata', count: 7}
 * })
 *
 * Параметры ограничены на сервере (LocationSearchParams): провайдер из белого списка, не более
 * 20 результатов, запрос до 100 символов.
 */
class BeeralexLocationController extends Controller
{
    public function configureActions()
    {
        return [
            'search' => [
                // подсказки доступны и гостям, данные только на чтение
                'prefilters' => [
                    new HttpMethod([HttpMethod::METHOD_GET, HttpMethod::METHOD_POST]),
                ],
            ],
        ];
    }

    public function init(): void
    {
        Loader::requireModule('beeralex.catalog');
    }

    public function searchAction(string $query = '', string $provider = '', int $count = 0): ?array
    {
        $params = LocationSearchParams::fromArray([
            'PROVIDER'       => $provider,
            'QUERY'          => $query,
            'COUNT'          => $count,
        ]);

        $result = $this->getSearchService()->safeSearch($params);
        if ($result['errors'] !== []) {
            foreach ($result['errors'] as $error) {
                $this->addError(new Error($error['message'], $error['code']));
            }

            return null;
        }

        return [
            'provider' => $result['provider'],
            'items'    => $result['items'],
        ];
    }

    protected function getSearchService(): LocationSearchService
    {
        return service(LocationSearchService::class);
    }
}
