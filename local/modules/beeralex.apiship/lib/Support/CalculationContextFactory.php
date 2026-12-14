<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

use Beeralex\Apiship\Contracts\PointServiceContract;
use Beeralex\Apiship\Dto\CalculationContext;
use Beeralex\Apiship\Dto\PointDto;
use Beeralex\Apiship\Enum\DeliveryType;
use Beeralex\Apiship\Enum\PickupType;
use Beeralex\Apiship\Options;
use Bitrix\Sale\Shipment;

class CalculationContextFactory
{
    /** @var array<int,PointDto|null> */
    protected array $points = [];

    public function __construct(
        protected readonly Options $options,
        protected readonly OrderAddressReader $addressReader,
        protected readonly PointServiceContract $pointService,
    ) {}

    /** @throws \InvalidArgumentException если для запроса не хватает данных */
    public function create(Shipment $shipment, ProfileConfig $config): CalculationContext
    {
        $order = $shipment->getOrder();
        $to = $order === null
            ? []
            : array_filter($this->addressReader->read($order), static fn($v) => $v !== null && $v !== '');

        $parcel = ShipmentParcelBuilder::build($shipment, [
            'weight' => $this->options->defaultWeight,
            'width'  => $this->options->defaultWidth,
            'height' => $this->options->defaultHeight,
            'length' => $this->options->defaultLength,
        ]);

        // у ТК может быть несколько подключений — считаем по выбранному
        $extraParams = [];
        if ($config->providerKey !== '' && ctype_digit($config->connectId) && (int)$config->connectId > 0) {
            // по OpenAPI значения extraParams — строки
            $extraParams[$config->providerKey . '.providerConnectId'] = (string)(int)$config->connectId;
        }

        $sender = $this->options->sender;
        $pickupType = $config->pickupType ?: ($config->pointInId > 0 ? PickupType::SELF_DELIVERY->value : null);
        $selfDelivery = $pickupType === PickupType::SELF_DELIVERY->value;
        $pointOutId = 0;
        if ($order !== null && $config->deliveryType !== DeliveryType::TO_DOOR->value && $config->providerKey !== '') {
            $selectedPointId = $this->addressReader->pickupPointId($order);
            if ($selectedPointId > 0) {
                if (!isset($this->points[$selectedPointId])) {
                    $this->points[$selectedPointId] = $this->pointService->getPoint((string)$selectedPointId);
                }
                $point = $this->points[$selectedPointId];
                if ($point !== null && $point->providerKey === $config->providerKey) {
                    $pointOutId = $selectedPointId;
                }
            }
        }

        // «Все типы»: без выбранного ПВЗ этой службы считаем только до двери, с ним — только до ПВЗ,
        // иначе может выбраться тариф до ПВЗ, который потом не оформить без pointOutId.
        $deliveryType = $config->deliveryType > 0
            ? $config->deliveryType
            : ($pointOutId > 0 ? DeliveryType::TO_POINT->value : DeliveryType::TO_DOOR->value);

        // Оценка наложенного платежа для учёта комиссий и ограничений тарифов; точная сумма
        // (с доставкой) формируется при создании заказа.
        $codCost = 0.0;
        if ($order !== null && CodResolver::sum($order, $config, $this->options->codPaySystemIds) > 0) {
            $codCost = (float)$parcel['assessedCost'];
        }

        $context = CalculationContext::make([
            // lat/lng нужны такси-службам, postIndex уходит как index
            'from' => array_filter([
                'city'          => $sender['city'] ?? null,
                'cityGuid'      => $sender['cityGuid'] ?? null,
                'region'        => $sender['region'] ?? null,
                'postIndex'     => $sender['postIndex'] ?? null,
                'lat'           => $sender['lat'] ?? null,
                'lng'           => $sender['lng'] ?? null,
                'addressString' => $sender['addressString'] ?? null,
                'countryCode'   => $sender['countryCode'] ?? 'RU',
            ], static fn($v) => $v !== null && $v !== ''),
            'to'     => $to,
            'places' => [[
                'weight' => $parcel['weight'],
                'width'  => $parcel['width'],
                'height' => $parcel['height'],
                'length' => $parcel['length'],
            ]],
            'assessedCost'  => $parcel['assessedCost'],
            'codCost'       => $codCost,
            'providerKeys'  => $config->providerKey !== '' ? [$config->providerKey] : [],
            'tariffIds'     => $config->tariffIds,
            'deliveryTypes' => [$deliveryType],
            'pickupTypes'   => $pickupType !== null ? [$pickupType] : [],
            // склад СД имеет смысл только при самозавозе
            'pointInId'     => $selfDelivery ? $config->pointInId : 0,
            'pointOutId'    => $pointOutId,
            'extraParams'   => $extraParams,
        ]);

        $errors = CalculationValidator::validate($context);
        if ($errors !== []) {
            throw new \InvalidArgumentException(implode('; ', $errors));
        }

        return $context;
    }
}
