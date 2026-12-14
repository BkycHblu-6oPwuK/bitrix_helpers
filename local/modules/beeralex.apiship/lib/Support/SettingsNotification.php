<?php

declare(strict_types=1);

namespace Beeralex\Apiship\Support;

use Beeralex\Apiship\Delivery\ApiShipHandler;
use Beeralex\Apiship\Options;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use Bitrix\Sale\Delivery\Services\Manager;

use function \Beeralex\Apiship\log;

final class SettingsNotification
{
    public const TAG_PREFIX = 'BEERALEX-APISHIP-REQUIRED-SETTINGS-';

    public static function isDeliveryActive(): bool
    {
        Loader::requireModule('sale');

        return (bool)Manager::getList([
            'select' => ['ID'],
            'filter' => [
                '=ACTIVE' => 'Y',
                '@CLASS_NAME' => [ApiShipHandler::class, '\\' . ApiShipHandler::class],
            ],
            'limit' => 1,
        ])->fetch();
    }

    public static function sync(Options $options): void
    {
        if (!static::isDeliveryActive()) {
            if (\CAdminNotify::GetList([], [
                'TAG' => static::TAG_PREFIX,
                'MODULE_ID' => 'beeralex.apiship',
            ])->Fetch()) {
                \CAdminNotify::DeleteByTag(static::TAG_PREFIX);
            }
            return;
        }

        $site = (string)Context::getCurrent()->getSite();
        $tag = static::TAG_PREFIX . ($site !== '' ? bin2hex($site) : 'COMMON') . '-END';
        $missing = RequiredSettings::missing($options);
        $message = 'ApiShip: доставка скрыта. Заполните обязательные настройки'
            . ($site !== '' ? ' для сайта ' . htmlspecialcharsbx($site) : '')
            . ': ' . htmlspecialcharsbx(implode(', ', $missing))
            . '. <a href="/bitrix/admin/settings.php?mid=beeralex.apiship'
            . ($site !== '' ? '&amp;site=' . rawurlencode($site) : '')
            . '">Открыть настройки</a>.';

        $existing = \CAdminNotify::GetList([], ['TAG' => $tag, 'MODULE_ID' => 'beeralex.apiship']);
        $current = null;
        while ($row = $existing->Fetch()) {
            if ($row['TAG'] === $tag) {
                $current = $row;
                break;
            }
        }

        if ($missing === []) {
            if ($current !== null) {
                \CAdminNotify::DeleteByTag($tag);
            }
            return;
        }

        if ($current !== null && $current['MESSAGE'] === $message) {
            return;
        }

        if (!\CAdminNotify::Add([
            'MODULE_ID' => 'beeralex.apiship',
            'TAG' => $tag,
            'MESSAGE' => $message,
            'ENABLE_CLOSE' => 'Y',
            'NOTIFY_TYPE' => \CAdminNotify::TYPE_ERROR,
        ])) {
            log('ApiShip: не удалось создать уведомление о настройках');
        }
    }
}
