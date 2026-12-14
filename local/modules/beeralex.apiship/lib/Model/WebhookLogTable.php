<?php
declare(strict_types=1);

namespace Beeralex\Apiship\Model;

use Beeralex\Core\Traits\TableManagerTrait;
use Bitrix\Main\ORM;
use Bitrix\Main\Type;

/**
 * Журнал входящих вебхуков ApiShip.
 *
 * EVENT_ID уникален (UNIQUE-индекс через install/index.php SQL, либо проверка перед вставкой
 * в WebhookLogRepository) — реализует идемпотентность обработки.
 */
class WebhookLogTable extends ORM\Data\DataManager
{
    use TableManagerTrait;

    public static function getTableName(): string
    {
        return 'beeralex_apiship_webhook_log';
    }

    public static function getMap(): array
    {
        return [
            new ORM\Fields\IntegerField('ID', [
                'primary'      => true,
                'autocomplete' => true,
            ]),

            new ORM\Fields\StringField('EVENT_ID', [
                'required' => true,
                'unique'   => true,
                'size'     => 128,
            ]),

            new ORM\Fields\StringField('EVENT_TYPE', [
                'required' => false,
                'nullable' => true,
                'size'     => 64,
            ]),

            new ORM\Fields\StringField('APISHIP_ORDER_ID', [
                'required' => false,
                'nullable' => true,
                'size'     => 64,
            ]),

            new ORM\Fields\TextField('RAW_BODY', [
                'required' => false,
                'nullable' => true,
            ]),

            // 0 = принято, 1 = обработано, 2 = ошибка
            new ORM\Fields\IntegerField('PROCESSED', [
                'default_value' => 0,
            ]),

            new ORM\Fields\TextField('ERROR_MESSAGE', [
                'required' => false,
                'nullable' => true,
            ]),

            new ORM\Fields\DatetimeField('CREATED_AT', [
                'default_value' => fn() => new Type\DateTime(),
            ]),
        ];
    }
}
