# Сервисы и API для разработчиков

[К руководству администратора](../README.md) · [Архитектура](architecture.md)

## Подключение

Контракты зарегистрированы в [`.settings.php`](../.settings.php) и доступны
через `service()`. Перед использованием подключите модуль:

```php
<?php

use Beeralex\Apiship\Contracts\OrderServiceContract;
use Bitrix\Main\Loader;

Loader::requireModule('beeralex.apiship');
$orders = service(OrderServiceContract::class);
```

Текущий проект требует PHP `^8.2` и перечисляет `apiship/apiship-sdk-php` в
корневом `composer.json` сайта; `beeralex.core` требует PHP `>=8.2`. Убедитесь,
что в PHP доступен `mbstring`, зависимости Composer установлены и autoload
проекта подключён при запуске Bitrix. `include.php` модуля сам по себе не
подключает `vendor/autoload.php`. Устанавливайте зависимости способом,
принятым в вашем проекте, с учётом его `composer.lock`; копирование одной
директории модуля не устанавливает SDK.

Для примеров ниже предполагается, что модуль уже подключён, а значения ID и
параметры взяты из вашего приложения. Методы могут обращаться к API и выбрасывать
исключения; обрабатывайте ошибки на границе приложения.

## Контракты сервисов

| Контракт | Основные методы |
| --- | --- |
| `CalculatorServiceContract` | `calculate(CalculationContext): TariffDto[]` |
| `ConnectionServiceContract` | `getConnections(array $filter = [], int $limit = 100, int $offset = 0): array` |
| `ProviderServiceContract` | `getProviders(...)`, `getTariffs(...)` |
| `PointServiceContract` | `getPoints(...)`, `getPoint(string $id)`, `setPickupPoint(int $bitrixOrderId, string $pointId)` |
| `OrderServiceContract` | `create(CreateOrderDto)`, `createForBitrixOrder(int)`, `getInfo(string)`, `cancel(string)`, `delete(string)` |
| `StatusServiceContract` | `getStatus(string)`, `getStatuses(array)` |
| `TrackingServiceContract` | `getHistory(string): array` |
| `CourierServiceContract` | `call(array): array`, `cancel(int): bool` |
| `WebhookServiceContract` | `getUrl()`, `list()`, `subscribe(...)`, `unsubscribe(...)`, `subscribeAll(...)`, `unsubscribeAll()`, `isAuthorized(...)`, `handle(...)` |

Точные сигнатуры и типы возвращаемых значений — в
[`lib/Contracts/`](../lib/Contracts/). Не все методы возвращают DTO: например,
списки подключений и служб возвращаются массивами. При сетевых ошибках или
ошибках API возможны исключения; некоторые методы дополнительно возвращают
`false` при неуспехе, как указано в их контрактах.
Подробное поведение каждого метода, фильтры и последствия операций с заказом
приведены в [справочнике API](api-reference.md).

## Создание заказа Bitrix в ApiShip

```php
<?php

use Beeralex\Apiship\Contracts\OrderServiceContract;

$orders = service(OrderServiceContract::class);
$result = $orders->createForBitrixOrder($bitrixOrderId);
$apiShipOrderId = $result->orderId; // string
```

Метод использует первую отгрузку ApiShip, сохраняет связь и при существующей
связи возвращает её ID. Повторный вызов для неопределённой отправки выполняет
только сверку, не новый POST. Порядок восстановления и его ограничения
описаны в [архитектуре](architecture.md#создание-заказа).

Для собственного сформированного заказа доступен `create(CreateOrderDto $dto)`:
`CreateOrderDto::make($data)` принимает массивы или вложенные DTO для `cost`,
`sender`, `recipient`, `places` и других блоков. Поля и единицы измерения
перечислены в [`CreateOrderDto`](../lib/Dto/CreateOrderDto.php). Положительный
`bitrixOrderId` включает локальную запись попытки; без него защита от дублей не
обеспечивается. Проверяйте обязательные поля и ограничения конкретной службы
по [спецификации ApiShip](https://api.apiship.ru/doc/).

## Расчёт тарифа

```php
<?php

use Beeralex\Apiship\Contracts\CalculatorServiceContract;
use Beeralex\Apiship\Dto\CalculationContext;

$context = CalculationContext::make([
    'from' => ['countryCode' => 'RU', 'city' => 'Москва'],
    'to' => ['countryCode' => 'RU', 'city' => 'Казань'],
    'places' => [['weight' => 1000, 'length' => 20, 'width' => 20, 'height' => 20]],
    'assessedCost' => 1000,
    'codCost' => 0,
    'deliveryTypes' => [1],
]);
$tariffs = service(CalculatorServiceContract::class)->calculate($context);
foreach ($tariffs as $tariff) {
    // $tariff — TariffDto: providerKey, tariffId, deliveryCost, daysMin, daysMax и др.
}
```

Вес — граммы, габариты — сантиметры, суммы — рубли. `pickupTypes` и
`deliveryTypes`: `1` — от/до двери, `2` — привоз/получение в пункте.
Дополнительные фильтры, даты, интервалы и параметры описаны в
[`CalculationContext`](../lib/Dto/CalculationContext.php). `CalculatorService`
возвращает все нормализованные тарифы; выбор самого дешёвого в профиле делает
`ProfileCalculatorService` через `TariffSelector`.

## Пункты выдачи

```php
<?php

use Beeralex\Apiship\Contracts\PointServiceContract;

$points = service(PointServiceContract::class);
$page = $points->getPoints(['city' => 'Москва', 'providerKey' => 'cdek'], 50, 0);
$items = $page['items']; // PointDto[]
$total = $page['total'];

// Вызывайте после выбора пункта для уже сохранённого заказа.
$saved = $points->setPickupPoint($bitrixOrderId, $pointId);
if (!$saved) {
    throw new \RuntimeException('Не удалось сохранить выбранный ПВЗ');
}
```

`setPickupPoint()` сохраняет ID в свойство с кодом из настроек и сохраняет
заказ. Для ещё не сохранённого заказа установите соответствующее свойство в
вашем процессе оформления. Фильтры формируются в формате query-filter ApiShip.

Пример отдельной реализации:
[компонент `beeralex:apiship.pvz`](https://github.com/BkycHblu-6oPwuK/bitrix_helpers/tree/main/local/components/beeralex/apiship.pvz).
Он не входит в модуль: принимает `LOCATION_GUID`, `LOCATION_CITY`,
`LOCATION_CODE` и `DELIVERY_ID`, получает пункты через `PointServiceContract`.
При необходимости адаптируйте обработку ошибок, шаблон и сохранение выбранного
ID в свойство заказа. Пример шаблона `checkout` зависит от `beeralex.api` и его
DTO; это зависимость шаблона, а не модуля ApiShip.

AJAX-действие `beeralex:apiship.api.PointsController.list` принимает GET с
непустым `filter`, `limit` (1–100) и `offset`, использует CSRF-фильтр Bitrix и
возвращает `items` и `total`. См.
[`PointsController`](../lib/Controllers/PointsController.php).

## Статусы и трекинг

```php
<?php

use Beeralex\Apiship\Contracts\StatusServiceContract;
use Beeralex\Apiship\Contracts\TrackingServiceContract;

$status = service(StatusServiceContract::class)->getStatus($apiShipOrderId);
$history = service(TrackingServiceContract::class)->getHistory($apiShipOrderId);
$statuses = service(StatusServiceContract::class)->getStatuses([$apiShipOrderId, '000123']);
```

`getStatuses()` сохраняет строковые ID, но возвращает только успешные результаты
из ответа API. По спецификации ApiShip за один запрос допустимо не более
100 ID; разбивайте более длинные списки самостоятельно. Методы получения
статуса не обновляют автоматически статус заказа Bitrix — для этого используется
обработка вебхука и настроенное сопоставление.

## Вебхуки и контроллеры

`WebhookServiceContract::list()` возвращает только подписки на текущий URL;
`subscribeAll($service->getUrl())` и `unsubscribeAll()` работают с ним же.
Вызов `handle(WebhookEventDto $event, string $rawBody)` возвращает `false` для
уже обработанного события. При прямом вызове авторизацию обязан проверить
вызывающий код; обычный вход через
[`WebhookController`](../lib/Controllers/WebhookController.php) проверяет секрет.
Не публикуйте секрет и ответы списка подписок в клиентском коде или логах.

Контроллер заказа `beeralex:apiship.api.OrderController.create` требует
авторизацию, POST, CSRF и права на создание заказа. Контроллер вебхуков доступен
по пути `/bitrix/services/main/ajax.php?action=beeralex:apiship.api.WebhookController.handle`
и использует секретный заголовок вместо сессионной авторизации.

## Расширенный SDK

Если метода нет в сервисном контракте, `service(ClientFactory::class)->getClient()`
возвращает `ExtendedApiship`. Помимо стандартных методов SDK он предоставляет
`connections()`, `webhooks()`, `externalTracking()`, `listsExtended()`,
`ordersExtended()`, `providerSpecific()`, `billing()` и `calculatorExtended()`.
Их сигнатуры находятся в [`Sdk/Api/`](../lib/Sdk/Api/) и
[`ExtendedApiship`](../lib/Sdk/ExtendedApiship.php). Эти низкоуровневые методы
не заменяют локальную связь заказа, контроль повторной отправки и другие правила
сервисного слоя.
