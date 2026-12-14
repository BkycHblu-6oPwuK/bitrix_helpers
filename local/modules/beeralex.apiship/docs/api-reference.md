# Справочник API модуля

[Руководство администратора](../README.md) · [Примеры](development.md) ·
[Архитектура](architecture.md)

Все имена ниже относятся к пространству `Beeralex\Apiship`. Сервисы из
`Contracts/` получаются через `service(ИмяКонтракта::class)` после
`Loader::requireModule('beeralex.apiship')`. Их реализации и зависимости
зарегистрированы в [`.settings.php`](../.settings.php). Сервисный слой может
выбросить `ApiShipException`, `ApiShipValidationException` или другое исключение
транспорта, Bitrix и PHP; не считайте отсутствие результата успешным запросом.

## Заказы

[`OrderServiceContract`](../lib/Contracts/OrderServiceContract.php):

| Метод | Поведение и результат |
| --- | --- |
| `createForBitrixOrder(int $bitrixOrderId): OrderResultDto` | Загружает заказ, использует первую отгрузку ApiShip, собирает запрос и сохраняет локальную попытку. При существующем ID возвращает его без нового POST. |
| `create(CreateOrderDto $dto): OrderResultDto` | Создаёт заказ из DTO. Положительный `bitrixOrderId` включает блокировку и сохранение попытки; без него локальная защита от дублей отсутствует. |
| `getInfo(string $apiShipOrderId): array` | Получает сведения из ApiShip; не обновляет автоматически локальную запись. |
| `cancel(string $apiShipOrderId): bool` | Отправляет отмену и после успеха помечает найденную локальную связь как `cancelled`, сохраняя ID. |
| `delete(string $apiShipOrderId): bool` | Отправляет удаление и после успеха удаляет найденную локальную запись связи. Это не удаляет журналы и не очищает трекинг отгрузки. |

`OrderResultDto` содержит `orderId` (строка) и `created` (строка даты или
`null`). Удаление или отмена вручную в ЛК не вызывает локальные методы и не
сбрасывает связь. Наличие сохранённого ID, включая ID отменённого заказа,
препятствует повторному созданию через `createForBitrixOrder()`. Вызов `delete()`
также делает запрос к ApiShip и не является универсальной кнопкой сброса, если
заказ уже удалён в ЛК или API отказывает. В модуле нет интерфейса для безопасного
сброса связи или принудительного пересоздания; согласуйте действие с ApiShip и
проверьте состояние старого заказа. Низкоуровневое изменение БД опасно дублями.

Если POST завершился неоднозначно, повторный вызов не отправляет заказ снова,
а ищет его по сохранённому `clientNumber` и `providerKey`. Если результат не
найден, попытка остаётся `creating`. См.
[сценарий восстановления](architecture.md#создание-заказа).

### `CreateOrderDto`

`CreateOrderDto::make(array $data)` принимает:

- `bitrixOrderId`, `clientNumber`, `providerKey`, `providerConnectId`,
  `tariffId`, `pickupType`, `deliveryType`, `pointInId`, `pointOutId`;
- вес `weight` в граммах и размеры `length`, `width`, `height` в сантиметрах;
- `cost` — массив или `CostDto`; `sender`, `recipient`, необязательный
  `returnAddress` — массивы или `RecipientDto`;
- `places` — массив грузовых мест `PlaceDto` либо соответствующих массивов с
  вложенным `items`; дополнительные услуги — `extraParams`.

Полный перечень полей и типы см. в
[`CreateOrderDto`](../lib/Dto/CreateOrderDto.php),
[`CostDto`](../lib/Dto/CostDto.php), [`RecipientDto`](../lib/Dto/RecipientDto.php),
[`PlaceDto`](../lib/Dto/PlaceDto.php) и [`ItemDto`](../lib/Dto/ItemDto.php).
`make()` нормализует значения, но не гарантирует, что заказ соответствует всем
условиям выбранной службы; проверяйте требования ApiShip. `toArray()` у DTO
разворачивает вложенные DTO в массивы.

Пример формы данных без отправки:

```php
<?php

use Beeralex\Apiship\Dto\CreateOrderDto;

$dto = CreateOrderDto::make([
    'bitrixOrderId' => $bitrixOrderId,
    'clientNumber' => $clientNumber,
    'providerKey' => $providerKey,
    'tariffId' => $tariffId,
    'pickupType' => 1,
    'deliveryType' => 1,
    'weight' => 1000,
    'cost' => ['assessedCost' => 100, 'codCost' => 0],
    'sender' => ['contactName' => 'Отправитель', 'phone' => '79990000000',
        'countryCode' => 'RU', 'city' => 'Москва'],
    'recipient' => ['contactName' => 'Получатель', 'phone' => '79990000001',
        'countryCode' => 'RU', 'city' => 'Казань'],
    'places' => [['placeNumber' => '1', 'weight' => 1000, 'items' => [[
        'description' => 'Товар', 'quantity' => 1, 'weight' => 1000,
        'cost' => 0, 'assessedCost' => 100,
    ]]]],
]);
```

Это пример структуры, а не универсальный валидный заказ: могут требоваться адрес,
подключение, дополнительные поля и услуги. Не выполняйте создание с тестовыми
данными в рабочем контуре.

## Расчёт

[`CalculatorServiceContract::calculate(CalculationContext $context)`](../lib/Contracts/CalculatorServiceContract.php)
возвращает `TariffDto[]`. Контекст собирается через `CalculationContext::make()`;
вес указывается в граммах, габариты — в сантиметрах, суммы — в рублях. Пустой
массив означает отсутствие нормализованных тарифов в ответе. Ошибки запроса
передаются исключением. Полученный `TariffDto` содержит `providerKey`, `tariffId`,
`tariffName`, `deliveryCost`, `daysMin`, `daysMax`, `deliveryType`, `pointIds`
и `isToPoint`. Пример вызова — в [руководстве](development.md#расчёт-тарифа).

Расчёт конкретной Bitrix-отгрузки через профиль дополнительно валидирует адрес
и место, выбирает тариф и сохраняет результат в служебное свойство заказа.
Прямой вызов `CalculatorServiceContract` этого не делает.

## Подключения и справочники

| Контракт и метод | Вход и выход |
| --- | --- |
| `ConnectionServiceContract::getConnections($filter, $limit, $offset)` | Массив подключений из `rows`; `$filter` — массив JSON-фильтра `/connections`. |
| `ProviderServiceContract::getProviders($limit, $offset, $filter)` | Массив служб с полями `key`, `name`, `description`. |
| `ProviderServiceContract::getTariffs($limit, $offset, $filter, $fields)` | Массив тарифов из `rows`. |

Порядок аргументов различается: у подключений первым идёт фильтр, у справочников
— `limit`. Для тарифов и служб фильтр преобразуется в query-filter; пример:
`['providerKey' => 'cdek']`. Конкретные допустимые поля определяет API ApiShip.

## Пункты выдачи

[`PointServiceContract`](../lib/Contracts/PointServiceContract.php):

- `getPoints(array $filter = [], int $limit = 50, int $offset = 0)` возвращает
  `['items' => PointDto[], 'total' => int]`; `total` берётся из метаданных ответа.
- `getPoint(string $id): ?PointDto` ищет пункт по ID и возвращает `null`, если
  результат пуст.
- `setPickupPoint(int $bitrixOrderId, string $pointId): bool` загружает и
  сохраняет заказ. `false` означает, что заказ или свойство не найдены либо
  сохранение не удалось; исключения также возможны.

Для оформления до ПВЗ ID необходимо сохранить в строковом свойстве заказа,
настроенном в модуле; для создания заказа он интерпретируется как числовой ID.
Структура результата — в [`PointDto`](../lib/Dto/PointDto.php). Контроллер
списка ограничивает `limit` диапазоном 1–100 и требует непустой фильтр, тогда
как прямой вызов сервиса использует переданные аргументы.

## Статусы и трекинг

- `StatusServiceContract::getStatus(string $id): StatusDto` запрашивает текущий
  статус. `StatusDto` содержит `orderId`, `key`, `name`, `date`.
- `getStatuses(array $ids): array` принимает строковые и целочисленные ID,
  возвращает только успешные статусы и не сообщает отдельным результатом об
  ошибках каждого ID. Ограничение API — 100 ID на запрос.
- `TrackingServiceContract::getHistory(string $id): array` возвращает `rows`
  истории из ответа API.

Эти методы не меняют статус Bitrix. Интеграция трекинга Bitrix использует ID
ApiShip как номер отслеживания; сопоставление её статусов находится в
[`ApiShipTracking`](../lib/Delivery/Tracking/ApiShipTracking.php) и отдельно от
настраиваемого сопоставления статусов заказа и отгрузки при вебхуке.

## Курьер

`CourierServiceContract::call(array $data): array` принимает поля запроса SDK
`CourierCallRequest` и возвращает `id`, `created`, `providerNumber`, `error`.
Проверяйте поле `error` ответа, а также обрабатывайте исключения.
`cancel(int $courierCallId): bool` отменяет вызов; при успешном запросе
возвращает `true`. Обязательные поля и доступные операции зависят от службы
доставки и спецификации ApiShip.

## Вебхуки

[`WebhookServiceContract`](../lib/Contracts/WebhookServiceContract.php):

| Метод | Поведение |
| --- | --- |
| `getUrl(): string` | Строит URL по схеме и host текущего HTTP-запроса. Для CLI контекст может не соответствовать публичному сайту. |
| `list(): array` | Возвращает только подписки на точный текущий URL. |
| `subscribe(string $url, string $type, array $extra = []): array` | Создаёт отдельную подписку на текущий URL. Заголовок авторизации через `$extra` задаёт вызывающий код. |
| `unsubscribe(string $uuid): bool` | Удаляет только найденную подписку текущего URL; иначе выбрасывает исключение. |
| `subscribeAll(string $url): void` | Создаёт недостающие подписки с секретом, проверяет конфликты и пытается восстановить прежнее состояние при сбое. |
| `unsubscribeAll(): void` | Удаляет подписки текущего URL с попыткой восстановления при частичной ошибке. |
| `isAuthorized(?string $headerValue): bool` | Проверяет непустой секрет и значение заголовка. |
| `handle(WebhookEventDto $event, string $rawBody): bool` | Обрабатывает событие; `false` — уже обработанный дубликат. Сам метод не выполняет авторизацию. |

В штатном контроллере каждый элемент входного JSON преобразуется в отдельное
событие и повторно кодируется перед передачей в `handle()`. При отсутствии ID
события его сериализованное тело используется для вычисления ключа дедупликации.
См. [особенности обработки событий без связи с заказом](architecture.md#вебхуки-и-статусы).

Точный формат событий и заголовков — в
[документации ApiShip](https://docs.apiship.ru/docs/api/webhooks/);
