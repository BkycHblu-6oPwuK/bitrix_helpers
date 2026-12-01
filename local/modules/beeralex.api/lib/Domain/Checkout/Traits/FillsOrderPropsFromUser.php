<?php

declare(strict_types=1);

namespace Beeralex\Api\Domain\Checkout\Traits;

use Beeralex\User\Contracts\UserRepositoryContract;
use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;
use Bitrix\Sale\Property;

/**
 * Подставляет в пустые свойства заказа данные текущего пользователя (имя, фамилия, email, телефон, ФИО).
 * Работает на событии sale:OnSaleComponentOrderProperties, то есть до выбора доставки.
 *
 * Какие свойства заполнять и откуда брать значения — {@see orderPropertyDefaultsFromUser()}.
 *
 * Требует {@see ApiCheckout} и модуль beeralex.user.
 */
trait FillsOrderPropsFromUser
{
    protected function bootFillsOrderPropsFromUser(): void
    {
        Loader::requireModule('beeralex.user');

        EventManager::getInstance()->addEventHandler(
            'sale',
            'OnSaleComponentOrderProperties',
            [$this, 'modifyOrderPropsBeforeDelivery']
        );
    }

    /**
     * @param array $arUserResult данные заказа и свойства пользователя
     */
    public function modifyOrderPropsBeforeDelivery(&$arUserResult)
    {
        $orderProps = (array)($arUserResult['ORDER_PROP'] ?? []);
        if ($orderProps === []) {
            return;
        }

        $user = \service(UserRepositoryContract::class)->getCurrentUser();
        if ($user === null) {
            return;
        }
        $defaults = $this->orderPropertyDefaultsFromUser($user);

        $props = Property::getList([
            'select' => ['ID', 'CODE'],
            'filter' => ['ID' => array_keys($orderProps)],
        ]);
        while ($prop = $props->fetch()) {
            $value = $defaults[$prop['CODE']] ?? '';
            if ($value !== '' && empty($arUserResult['ORDER_PROP'][$prop['ID']])) {
                $arUserResult['ORDER_PROP'][$prop['ID']] = $value;
            }
        }
    }

    /**
     * Код свойства заказа => значение по умолчанию из профиля пользователя. Переопределите для своих свойств.
     *
     * @return array<string,string>
     */
    protected function orderPropertyDefaultsFromUser(object $user): array
    {
        return [
            'NAME'      => (string)$user->getName(),
            'LAST_NAME' => (string)$user->getLastName(),
            'EMAIL'     => (string)$user->getEmail(),
            'PHONE'     => (string)$user->getPhoneAsString(),
            'FIO'       => (string)$user->getFullName(),
        ];
    }
}
