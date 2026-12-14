<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

use Bitrix\Main\Loader;
use Bitrix\Sale\Internals\OrderPropsGroupTable;
use Bitrix\Sale\Internals\OrderPropsTable;
use Bitrix\Sale\Internals\PersonTypeTable;
use Bitrix\Sale\Registry;
use function Beeralex\Apiship\log;

/**
 * Служебное свойство заказа с рассчитанным тарифом (API_SHIP_CALCULATED_TARIFF) — по одному
 * на каждый тип плательщика. Вызывается при установке, при добавлении типа плательщика
 * и на странице настроек модуля (для типов, добавленных до регистрации обработчика).
 */
final class OrderPropertyInstaller
{
    public const CODE = 'API_SHIP_CALCULATED_TARIFF';
    public const GROUP_NAME = 'ApiShip';

    public static function ensure(?int $personTypeId = null): void
    {
        Loader::requireModule('sale');

        $filter = $personTypeId !== null ? ['=ID' => $personTypeId] : [];
        $personTypes = PersonTypeTable::getList(['select' => ['ID'], 'filter' => $filter])->fetchAll();
        if ($personTypes === []) {
            return;
        }

        $personTypeIds = array_map(static fn(array $row): int => (int)$row['ID'], $personTypes);
        $existing = [];
        $rows = OrderPropsTable::getList([
            'select' => ['PERSON_TYPE_ID'],
            'filter' => ['=CODE' => static::CODE, '@PERSON_TYPE_ID' => $personTypeIds],
        ]);
        while ($row = $rows->fetch()) {
            $existing[(int)$row['PERSON_TYPE_ID']] = true;
        }

        foreach ($personTypeIds as $id) {
            if ($id <= 0 || isset($existing[$id])) {
                continue;
            }

            $groupId = static::groupId($id);
            if ($groupId <= 0) {
                continue;
            }

            $result = OrderPropsTable::add([
                'PERSON_TYPE_ID' => $id,
                'NAME' => 'Рассчитанный тариф ApiShip',
                'DESCRIPTION' => 'Свойство заказа хранит JSON-карту {"<deliveryId>": {"tariffId": 19, "deliveryType": 1}} (deliveryType - 1 — до двери, 2 — до ПВЗ)',
                'CODE' => static::CODE,
                'TYPE' => 'STRING',
                'REQUIRED' => 'N',
                'DEFAULT_VALUE' => '',
                'SORT' => 500,
                'USER_PROPS' => 'N',
                'IS_LOCATION' => 'N',
                'IS_LOCATION4TAX' => 'N',
                'IS_PROFILE_NAME' => 'N',
                'IS_PAYER' => 'N',
                'IS_EMAIL' => 'N',
                'IS_ZIP' => 'N',
                'IS_PHONE' => 'N',
                'IS_ADDRESS' => 'N',
                'IS_ADDRESS_FROM' => 'N',
                'IS_ADDRESS_TO' => 'N',
                'PROPS_GROUP_ID' => $groupId,
                'UTIL' => 'Y',
                'MULTIPLE' => 'N',
                'ACTIVE' => 'Y',
                'SETTINGS' => '',
                'ENTITY_REGISTRY_TYPE' => Registry::REGISTRY_TYPE_ORDER,
                'ENTITY_TYPE' => Registry::ENTITY_ORDER,
            ]);
            if (!$result->isSuccess()) {
                log('ApiShip: не удалось создать свойство ' . static::CODE . " для типа плательщика #{$id}: "
                    . implode('; ', $result->getErrorMessages()));
            }
        }
    }

    public static function remove(): void
    {
        Loader::requireModule('sale');

        $rows = OrderPropsTable::getList(['select' => ['ID'], 'filter' => ['=CODE' => static::CODE]]);
        while ($row = $rows->fetch()) {
            \CSaleOrderProps::Delete((int)$row['ID']);
        }
    }

    /** Последняя группа свойств типа плательщика; если групп нет — создаётся группа «ApiShip». */
    protected static function groupId(int $personTypeId): int
    {
        $group = OrderPropsGroupTable::getList([
            'filter' => ['=PERSON_TYPE_ID' => $personTypeId],
            'order' => ['ID' => 'DESC'],
            'select' => ['ID'],
            'limit' => 1,
        ])->fetch();
        if ($group) {
            return (int)$group['ID'];
        }

        $result = OrderPropsGroupTable::add([
            'PERSON_TYPE_ID' => $personTypeId,
            'NAME' => static::GROUP_NAME,
            'SORT' => 1000,
        ]);
        if (!$result->isSuccess()) {
            log("ApiShip: не удалось создать группу свойств для типа плательщика #{$personTypeId}: "
                . implode('; ', $result->getErrorMessages()));
            return 0;
        }

        return (int)$result->getId();
    }
}
