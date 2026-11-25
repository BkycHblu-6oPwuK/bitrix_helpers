# beeralex:location

Поиск локаций из двух источников с единым форматом ответа. Компонент использует классы и DI-сервисы
модуля `beeralex.catalog`.

Код локации Bitrix (`code`) отдаёт только провайдер `bitrix`. Для DaData компонент его не определяет: подсказке он не нужен.

| PROVIDER | Источник | Что в ответе |
|---|---|---|
| `bitrix` | `Beeralex\Core\Service\LocationService::find()` | `id`, `code`, `name`, `fullName`, `type`, `path` |
| `dadata` | `Dadata\DadataClient` из DI `beeralex.catalog` | то же + `guid` (ФИАС), координаты, индекс, часовой пояс, ОКАТО/ОКТМО, регион/район/город/посёлок |

## Параметры

| Параметр | По умолчанию | |
|---|---|---|
| `PROVIDER` | `bitrix` | `bitrix` или `dadata` |
| `QUERY` | | строка поиска (теги вырезаются, до 100 символов) |
| `COUNT` | `7` | от 1 до 20 |
| `MIN_QUERY_LENGTH` | `2` | более короткий запрос возвращает пустой список без обращения к источнику |
| `DADATA_FILTER` | `Y` | убрать «территории» (СНТ, ГСК и т.п.) через `LocationSuggestionFilter` |
| `DADATA_FROM_BOUND` / `DADATA_TO_BOUND` | `city` / `settlement` | уровни поиска DaData |
| `DADATA_COUNTRY` | пусто | ISO-код страны, например `RU` |
| `CACHE_TIME` | `3600` | кеш результатов в `/beeralex/location`, `0` — выключить. Общий для class.php и ajax.php |

`path` — вышестоящие уровни от крупного к мелкому без самой локации. `guid` — ФИАС-идентификатор населённого
пункта; именно он нужен ApiShip как `cityGuid`.

## Подключение

**Через class.php** (шаблон проекта сам формирует вывод; результат также возвращает `IncludeComponent`):

```php
$APPLICATION->IncludeComponent('beeralex:location', '.default', [
    'PROVIDER' => 'dadata',
    'QUERY' => $query,
]);
```

В `$arResult`: `PROVIDER`, `QUERY`, `ITEMS` (ключи элементов в `UPPER_SNAKE_CASE`), `ERRORS`
(`[['CODE' => ..., 'MESSAGE' => ...]]`). Пример шаблона с записью в `ApiResult` —
`local/templates/.default/components/beeralex/location/.default`.

**Через ajax.php** (обычный сайт):

```js
BX.ajax.runComponentAction('beeralex:location', 'search', {
    mode: 'ajax',
    data: {query: 'мыти', provider: 'dadata', count: 7},
}).then(r => r.data.items)
```

Ответ: `{provider, items: [...]}`, ключи элементов в `camelCase`. Клиент может выбрать только провайдера из
белого списка и `count` до 20.

## Новый провайдер

Класс, реализующий `Beeralex\Catalog\Location\Contracts\LocationProvider` (`code()` и `search()`), и строка с его
фабрикой в DI-регистрации `LocationSearchService` в `.settings.php` (а также значение в `.parameters.php` и
`LocationSearchParams::PROVIDERS`).
