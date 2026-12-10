<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Controllers;

use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Error;
use Beeralex\Apiship\Contracts\PointServiceContract;

/**
 * Ajax-контроллер для работы с ПВЗ.
 * Вызов: BX.ajax.runAction('beeralex:apiship.api.PointsController.list', {data: {filter: {city: 'Moscow'}, limit: 50, offset: 0}}).
 * URL: /bitrix/services/main/ajax.php?action=beeralex:apiship.api.PointsController.list
 *
 */
class PointsController extends Controller
{
    public function configureActions(): array
    {
        return [
            'list'   => ['prefilters' => [
                new \Bitrix\Main\Engine\ActionFilter\HttpMethod([\Bitrix\Main\Engine\ActionFilter\HttpMethod::METHOD_GET]),
                new \Bitrix\Main\Engine\ActionFilter\Csrf(),
            ]],
        ];
    }

    /**
     * Список ПВЗ с пагинацией.
     * Параметры (GET/POST): filter[city], filter[providerKey], filter[type], filter[cod] и др.;
     *                       limit (default 50), offset (default 0).
     *
     * @return array{items: array[], total: int}|null
     */
    public function listAction(): ?array
    {
        $request = $this->getRequest();
        $filter  = (array)($request->get('filter') ?? []);
        if (empty($filter)) {
            $this->addError(new Error('Filter cannot be empty'));
            return null;
        }
        $limit   = max(1, min(100, (int)($request->get('limit') ?? 50)));
        $offset  = max(0, (int)($request->get('offset') ?? 0));

        try {
            $result = \service(PointServiceContract::class)->getPoints($filter, $limit, $offset);
        } catch (\Throwable $e) {
            $this->addError(new Error($e->getMessage()));
            return null;
        }

        $items = array_map(fn($dto) => $dto->toArray(), $result['items']);

        return ['items' => $items, 'total' => $result['total']];
    }
}
