<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

use Beeralex\Api\Domain\Checkout\Location\CheckoutLocationResolver;
use Beeralex\Api\Domain\Checkout\Location\LocationInput;
use Beeralex\Catalog\Location\Contracts\BitrixLocationResolverContract;

/**
 * Определение локации Bitrix по выбранной в подсказках локации. Это не действие, а этап создания заказа:
 * выполняется в начале createOrder() на каждом запросе, где клиент прислал `location`.
 *
 * Клиент присылает в запросе оформления (рядом с обычными полями формы):
 *     location[address]      — полный адрес (unrestrictedValue подсказки), обязателен
 *     location[city], location[cityGuid], location[postalCode], location[countryCode] — необязательны
 * Дальше значения лежат в запросе как ORDER_PROP_<ID>, и штатный компонент читает их как введённые
 * пользователем: код локации — в свойство LOCATION, остальное — по {@see locationPropertyMap()}.
 * Заказ создаётся уже с найденной локацией, доставки считаются для неё в том же запросе.
 *
 * Если локацию определить не удалось, в блок REGION добавляется ошибка (blockErrors в ответе, сохранение
 * заказа блокируется), значения свойств остаются теми, что прислал клиент.
 *
 * Дополнительно: API всегда работает с кодами локаций, поэтому `location_type=code` выставляется по
 * умолчанию — иначе штатный компонент примет код за ID локации.
 *
 * Требует {@see ApiCheckout} и модуль beeralex.catalog.
 */
trait ResolvesLocation
{
    private ?CheckoutLocationResolver $checkoutLocationResolver = null;

    protected function makeUserResultArray()
    {
        $this->resolveCheckoutLocation();

        parent::makeUserResultArray();
    }

    protected function resolveCheckoutLocation(): void
    {
        $valuesToSet = [];
        if ($this->request->get('location_type') === null) {
            $valuesToSet['location_type'] = 'code';
        }

        $input = LocationInput::fromRequest($this->request->get('location'));
        if ($input === null) {
            return;
        }

        $code = null;
        try {
            $code = $this->getCheckoutLocationResolver()->resolve($input);
        } catch (\Throwable $e) {
            \AddMessage2Log('beeralex.api checkout: ' . $e->getMessage(), 'beeralex.api');
        }

        if ($code === null) {
            $this->addError('Не удалось определить местоположение', static::REGION_BLOCK);

            return;
        }

        $valuesToSet = array_merge($valuesToSet, $this->getParamsLocationToRequest($code, $input));
        $this->requestService->setRequestValues($this->request, $valuesToSet);
    }

    /** Кладёт код локации и данные выбранной локации в запрос как значения свойств заказа. */
    protected function getParamsLocationToRequest(string $locationCode, LocationInput $input): array
    {
        $valuesToSet = [];
        $props = $this->getOrderPropertyList($this->resolvePersonTypeId());

        $locationProp = $props[$this->locationPropertyCode()] ?? null;
        if ($locationProp === null) {
            $this->addError(
                'У типа плательщика нет свойства заказа ' . $this->locationPropertyCode(),
                static::REGION_BLOCK
            );

            return [];
        }
        $valuesToSet['ORDER_PROP_' . $locationProp['ID']] = $locationCode;

        foreach ($this->locationPropertyMap() as $propCode => $field) {
            $value = (string)($input->{$field} ?? '');
            if ($value !== '' && isset($props[$propCode])) {
                $valuesToSet['ORDER_PROP_' . $props[$propCode]['ID']] = $value;
            }
        }
        return $valuesToSet;
    }

    /** Код свойства заказа с типом «Местоположение». */
    protected function locationPropertyCode(): string
    {
        return 'LOCATION';
    }

    /**
     * Код свойства заказа => поле {@see LocationInput}. Свойства, которых нет у типа плательщика, пропускаются.
     *
     * @return array<string,string>
     */
    protected function locationPropertyMap(): array
    {
        return [
            'CITY'         => 'city',
            'CITY_GUID'    => 'cityGuid',
            'ZIP'          => 'postalCode',
            'COUNTRY_CODE' => 'countryCode',
        ];
    }

    protected function getCheckoutLocationResolver(): CheckoutLocationResolver
    {
        return $this->checkoutLocationResolver ??= new CheckoutLocationResolver(
            \service(BitrixLocationResolverContract::class)
        );
    }
}
