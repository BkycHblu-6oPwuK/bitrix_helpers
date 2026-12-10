<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Service;

use Apiship\Entity\Response\Part\Lists\Point;
use Apiship\Exception\ResponseException;
use Beeralex\Apiship\Support\ClientFactory;
use Beeralex\Apiship\Contracts\PointServiceContract;
use Beeralex\Apiship\Dto\PointDto;
use Beeralex\Apiship\Exception\ApiShipException;
use Beeralex\Apiship\Options;
use Beeralex\Apiship\Support\QueryFilterBuilder;
use Beeralex\Core\Traits\Cacheable;
use Bitrix\Sale\Order;

class PointService implements PointServiceContract
{
    use Cacheable;

    public function __construct(
        protected readonly ClientFactory $clientFactory,
        protected readonly Options $options,
    ) {}

    /**
     * @return array{items: PointDto[], total: int}
     */
    public function getPoints(array $filter = [], int $limit = 50, int $offset = 0): array
    {
        return $this->getCached(
            $this->getCacheSettingsDto(
                time: $this->options->cacheEnabled ? $this->options->cacheTtl : 0,
                key: $this->generateCacheId($filter, $limit, $offset),
                dir: '/beeralex/apiship/points'
            ),
            function () use ($filter, $limit, $offset): array {
                $filterStr = QueryFilterBuilder::build($filter);

                try {
                    $response = $this->clientFactory->getClient()->lists()->getPoints($limit, $offset, $filterStr);
                } catch (ResponseException $e) {
                    throw new ApiShipException($e->getErrorMessage() ?: $e->getMessage(), (int)$e->getCode(), $e);
                }

                $raw = is_string($response->getOriginJson())
                    ? json_decode($response->getOriginJson(), true)
                    : [];
                $total = (int)(($raw['meta']['total'] ?? $raw['meta']['count'] ?? 0));

                $items = [];
                foreach ($response->getResults() ?? [] as $point) {
                    $items[] = $this->toDto($point);
                }

                return ['items' => $items, 'total' => $total];
            }
        );
    }

    public function getPoint(string $id): ?PointDto
    {
        $result = $this->getPoints(['id' => $id], 1, 0);
        return $result['items'][0] ?? null;
    }

    /**
     * Загружает заказ, сохраняет свойство и заказ с указанным пунктом самовывоза
     * @throws \Throwable В случае ошибки при загрузке или сохранении заказа.
     */
    public function setPickupPoint(int $bitrixOrderId, string $pointId): bool
    {
        $order = Order::load($bitrixOrderId);
        if ($order === null) {
            return false;
        }

        $result = $this->setPickupPointOrderProperty($order, $this->options->propPickupPointId, $pointId);
        return $result && $order->save()->isSuccess();
    }

    /**
     * Устанавливает значение свойства заказа с указанным кодом на указанный пункт самовывоза.
     * @throws \Throwable В случае ошибки при установке значения свойства заказа.
     * @return bool Результат установки значения свойства заказа.
     */
    public function setPickupPointOrderProperty(Order $order, string $propCode, string $pointId): bool
    {
        $properties = $order->getPropertyCollection();
        $prop = $properties->getItemByOrderPropertyCode($propCode);
        if ($prop === null) {
            return false;
        }

        $result = $prop->setValue($pointId);
        return $result->isSuccess();
    }

    protected function toDto(Point $point): PointDto
    {
        $metro = $point->getMetro();
        $extra = $point->getExtra();

        return PointDto::make([
            'id'                        => $point->getId(),
            'providerKey'               => $point->getProviderKey(),
            'type'                      => $point->getType(),
            'availableOperation'        => $point->getAvailableOperation(),
            'lat'                       => $point->getLat(),
            'lng'                       => $point->getLng(),
            'code'                      => $point->getCode(),
            'postIndex'                 => $point->getPostIndex(),
            'countryCode'               => $point->getCountryCode(),
            'region'                    => $point->getRegion(),
            'regionType'                => $point->getRegionType(),
            'area'                      => $point->getArea(),
            'city'                      => $point->getCity(),
            'cityGuid'                  => $point->getCityGuid(),
            'cityType'                  => $point->getCityType(),
            'community'                 => $point->getCommunity(),
            'communityGuid'             => $point->getCommunityGuid(),
            'communityType'             => $point->getCommunityType(),
            'street'                    => $point->getStreet(),
            'streetType'                => $point->getStreetType(),
            'house'                     => $point->getHouse(),
            'block'                     => $point->getBlock(),
            'office'                    => $point->getOffice(),
            'url'                       => $point->getUrl(),
            'email'                     => $point->getEmail(),
            'phone'                     => $point->getPhone(),
            'timetable'                 => $point->getTimetable(),
            'worktime'                  => $point->getWorktime(),
            'fittingRoom'               => $point->getFittingRoom(),
            'name'                      => $point->getName(),
            'photos'                    => $point->getPhotos(),
            'metro'                     => $metro === null ? null : array_map(
                static fn($item): array => [
                    'name'     => $item->getName(),
                    'distance' => $item->getDistance(),
                    'line'     => $item->getLine(),
                ],
                $metro
            ),
            'extra'                     => $extra === null ? null : array_map(
                static fn($item): array => [
                    'key'   => $item->getKey(),
                    'value' => $item->getValue(),
                ],
                $extra
            ),
            'cod'                       => $point->getCod(),
            'paymentCash'               => $point->getPaymentCash(),
            'paymentCard'               => $point->getPaymentCard(),
            'multiplaceDeliveryAllowed' => $point->getMultiplaceDeliveryAllowed(),
            'address'                   => $point->getAddress(),
            'description'               => $point->getDescription(),
            'limits'                    => $point->getLimits(),
        ]);
    }
}
