<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Delivery;

use Beeralex\Apiship\Enum\DeliveryType;
use Beeralex\Apiship\Exception\ApiShipProfileCalculationException;
use Beeralex\Apiship\Enum\PickupType;
use Beeralex\Apiship\Options;
use Beeralex\Apiship\Service\ProfileCalculatorService;
use Beeralex\Apiship\Support\CalculatedTariffStore;
use Beeralex\Apiship\Support\ProfileConfig;
use Beeralex\Apiship\Support\ProfileFormOptions;
use Beeralex\Apiship\Support\RequiredSettings;
use Beeralex\Apiship\Support\SettingsNotification;
use Bitrix\Main\Context;
use Bitrix\Main\Error;
use Bitrix\Sale\Delivery\CalculationResult;
use Bitrix\Sale\Delivery\Services\Base;
use Bitrix\Sale\Shipment;

/**
 * Профиль доставки ApiShip. Только Bitrix-обвязка: форма настроек, совместимость, маппинг результата.
 * Расчёт — {@see ProfileCalculatorService}, списки формы — {@see ProfileFormOptions}.
 */
class ApiShipProfile extends Base
{
    /** @var string */
    protected $handlerCode = 'BEERALEX_APISHIP';

    protected static $isProfile = true;

    public function __construct(array $initParams)
    {
        parent::__construct($initParams);
        $this->setTrackingClass(Tracking\ApiShipTracking::class);
    }

    public static function isProfile(): bool
    {
        return true;
    }

    public static function canHasProfiles(): bool
    {
        return false;
    }

    public function getProfilesList(): array
    {
        return [];
    }

    public static function getClassTitle(): string
    {
        return 'ApiShip: профиль ТК';
    }

    public static function getClassDescription(): string
    {
        return 'Профиль конкретной службы доставки из ЛК ApiShip. Выберите подключение из списка.';
    }

    /** Скрывает способ, пока не заполнены настройки модуля или не выбрано подключение. */
    public function isCompatible(Shipment $shipment): bool
    {
        $options = \service(Options::class);
        if (Context::getCurrent()->getRequest()->isAdminSection()) {
            SettingsNotification::sync($options);
        }

        return RequiredSettings::missing($options) === [] && $this->profileConfig()->providerKey !== '';
    }

    public function getConfigStructure(): array
    {
        $config = $this->profileConfig();
        $form = \service(ProfileFormOptions::class);

        return [
            'MAIN' => [
                'NAME'  => 'Настройки профиля',
                'ITEMS' => [
                    'CONNECTION_KEY' => [
                        'TYPE'     => 'ENUM',
                        'NAME'     => 'Подключение к СД (из ЛК ApiShip)',
                        'OPTIONS'  => $form->connectionOptions((string)($this->getMainConfig()['CONNECTION_KEY'] ?? '')),
                        'REQUIRED' => 'Y',
                    ],
                    'DELIVERY_TYPE' => [
                        'TYPE'    => 'ENUM',
                        'NAME'    => 'Тип доставки (как клиент получит заказ)',
                        'OPTIONS' => ['' => '— все типы —'] + DeliveryType::options(),
                    ],
                    'TARIFF_ID' => [
                        'TYPE'     => 'ENUM',
                        'MULTIPLE' => 'Y',
                        'NAME'     => $config->providerKey === ''
                            ? 'Тариф (список появится после сохранения подключения)'
                            : 'Тариф (пусто — расчёт всех тарифов ТК, выбирается самый дешёвый)',
                        'OPTIONS'  => $form->tariffOptions($config),
                    ],
                    'PICKUP_TYPE' => [
                        'TYPE'    => 'ENUM',
                        'NAME'    => 'Тип забора (как заказ будет передан в СД)',
                        'OPTIONS' => ['' => '— все типы —'] + PickupType::options(),
                    ],
                    'POINT_IN_ID' => [
                        'TYPE' => 'ENUM',
                        'NAME' => 'Пункт приёма СД (pointInId) — при самозавозе',
                        'OPTIONS' => $form->pointInOptions($config),
                    ],
                    'COD_FOR_ALL' => [
                        'TYPE'    => 'Y/N',
                        'NAME'    => 'Создавать все заказы с наложенным платежом (неоплаченный остаток заказа взимается с получателя)',
                        'DEFAULT' => 'N',
                    ],
                ],
            ],
        ];
    }

    protected function calculateConcrete(Shipment $shipment): CalculationResult
    {
        $result = new CalculationResult();
        try {
            $tariff = \service(ProfileCalculatorService::class)->calculate($shipment, $this->profileConfig());
        } catch (ApiShipProfileCalculationException $e) {
            $result->addError(new Error($e->getMessage(), 'APISHIP_CALCULATION_ERROR'));
            return $result;
        }

        if ($tariff === null) {
            $result->addError(new Error('Не удалось рассчитать стоимость доставки', 'APISHIP_NO_TARIFF'));
            return $result;
        }
        $result->setDeliveryPrice($tariff->deliveryCost);
        $result->setPeriodFrom($tariff->daysMin);
        $result->setPeriodTo($tariff->daysMax);
        $result->setPeriodType(CalculationResult::PERIOD_TYPE_DAY);

        $order = $shipment->getOrder();
        if ($order !== null) {
            \service(CalculatedTariffStore::class)->save($order, (int)$this->getId(), $tariff);
        }

        return $result;
    }

    protected function profileConfig(): ProfileConfig
    {
        return ProfileConfig::fromArray($this->getMainConfig());
    }

    /** @return array<string,mixed> */
    protected function getMainConfig(): array
    {
        return $this->getConfigValues()['MAIN'] ?? [];
    }
}
