<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

$bounds = [
    'country' => 'Страна', 'region' => 'Регион', 'area' => 'Район', 'city' => 'Город',
    'settlement' => 'Населённый пункт', 'street' => 'Улица', 'house' => 'Дом',
];

$arComponentParameters = [
    'GROUPS' => [
        'DADATA' => ['NAME' => 'DaData'],
    ],
    'PARAMETERS' => [
        'PROVIDER' => [
            'PARENT' => 'BASE',
            'NAME' => 'Источник локаций',
            'TYPE' => 'LIST',
            'VALUES' => [
                'bitrix' => 'Стандартные локации Bitrix',
                'dadata' => 'DaData (модуль beeralex.catalog)',
            ],
            'DEFAULT' => 'bitrix',
        ],
        'QUERY' => [
            'PARENT' => 'BASE',
            'NAME' => 'Поисковый запрос',
            'TYPE' => 'STRING',
            'DEFAULT' => '',
        ],
        'COUNT' => [
            'PARENT' => 'BASE',
            'NAME' => 'Количество результатов (до 20)',
            'TYPE' => 'STRING',
            'DEFAULT' => '7',
        ],
        'MIN_QUERY_LENGTH' => [
            'PARENT' => 'BASE',
            'NAME' => 'Минимальная длина запроса',
            'TYPE' => 'STRING',
            'DEFAULT' => '2',
        ],
        'DADATA_FILTER' => [
            'PARENT' => 'DADATA',
            'NAME' => 'Убирать «территории» (СНТ, ГСК, промзоны и т.п.)',
            'TYPE' => 'CHECKBOX',
            'DEFAULT' => 'Y',
        ],
        'DADATA_FROM_BOUND' => [
            'PARENT' => 'DADATA',
            'NAME' => 'Искать от уровня',
            'TYPE' => 'LIST',
            'VALUES' => $bounds,
            'DEFAULT' => 'city',
        ],
        'DADATA_TO_BOUND' => [
            'PARENT' => 'DADATA',
            'NAME' => 'Искать до уровня',
            'TYPE' => 'LIST',
            'VALUES' => $bounds,
            'DEFAULT' => 'settlement',
        ],
        'DADATA_COUNTRY' => [
            'PARENT' => 'DADATA',
            'NAME' => 'Ограничить страной (ISO, например RU; пусто — без ограничения)',
            'TYPE' => 'STRING',
            'DEFAULT' => 'RU',
        ],
        'CACHE_TIME' => ['DEFAULT' => 3600],
    ],
];
