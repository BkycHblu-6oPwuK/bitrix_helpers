<?php

/** @var CMain $APPLICATION */
global $APPLICATION;

if ($APPLICATION->GetGroupRight('beeralex.apiship') < 'R') {
    return [];
}

return [
    [
        'parent_menu' => 'global_menu_store',
        'section'     => 'beeralex_apiship',
        'sort'        => 1000,
        'text'        => 'ApiShip: вебхуки',
        'title'       => 'Подписка на вебхуки ApiShip',
        'url'         => '/bitrix/admin/beeralex_apiship_webhooks.php?lang=' . LANGUAGE_ID,
        'icon'        => 'sale_menu_icon_delivery',
        'items_id'    => 'menu_beeralex_apiship',
    ],
];
