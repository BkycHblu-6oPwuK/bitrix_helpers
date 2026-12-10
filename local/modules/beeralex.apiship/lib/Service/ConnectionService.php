<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Service;

use Apiship\Exception\ResponseException;
use Beeralex\Apiship\Support\ClientFactory;
use Beeralex\Apiship\Contracts\ConnectionServiceContract;
use Beeralex\Apiship\Exception\ApiShipException;
use Beeralex\Apiship\Options;
use Beeralex\Core\Traits\Cacheable;

class ConnectionService implements ConnectionServiceContract
{
    use Cacheable;

    public function __construct(
        protected readonly ClientFactory $clientFactory,
        protected readonly Options $options,
    ) {}

    /**
     * @return array<int,array<string,mixed>>
     * @throws ApiShipException
     */
    public function getConnections(array $filter = [], int $limit = 100, int $offset = 0): array
    {
        $cached = $this->getCached(
            $this->getCacheSettingsDto(
                time: $this->options->cacheEnabled ? $this->options->cacheTtl : 0,
                key: $this->generateCacheId($filter, $limit, $offset),
                dir: '/beeralex/apiship/connections'
            ),
            function () use ($filter, $limit, $offset): array {
                try {
                    $response = $this->clientFactory->getClient()->connections()->list($offset, $limit, $filter);
                } catch (ResponseException $e) {
                    throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
                }

                $rows = $response->get('rows');

                return ['items' => is_array($rows) ? array_values($rows) : []];
            }
        );

        return $cached['items'];
    }
}
