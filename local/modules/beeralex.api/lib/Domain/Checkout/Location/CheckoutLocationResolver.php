<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Location;

use Beeralex\Catalog\Location\Contracts\BitrixLocationResolverContract;

/**
 * Определяет код локации Bitrix по выбранной пользователем локации. Вызывается в начале создания заказа
 * на каждом запросе, поэтому помнит результат в пределах запроса (заказ может создаваться несколько раз);
 * между запросами результат кеширует сам резолвер.
 */
class CheckoutLocationResolver
{
    /** @var array<string,string|null> */
    private array $memo = [];

    public function __construct(private readonly BitrixLocationResolverContract $resolver) {}

    /**
     * @return string|null код локации Bitrix; null — локация не найдена
     * @throws \Throwable если источник (DaData) недоступен: решает вызывающий
     */
    public function resolve(LocationInput $input): ?string
    {
        if (!array_key_exists($input->address, $this->memo)) {
            $code = $this->resolver->getBitrixLocationByAddress($input->address);
            $this->memo[$input->address] = is_string($code) && $code !== '' ? $code : null;
        }

        return $this->memo[$input->address];
    }
}
