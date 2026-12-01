# Оформление заказа: трейты для `beeralex:sale.order.ajax`

Компонент `local/components/beeralex/sale.order.ajax` наследует штатный `SaleOrderAjax` и собирается из трейтов этой
папки. В самом классе остаётся только `prepareResultArray()` — сборка `JS_DATA` билдерами. Всё остальное подключается
строкой `use`: нужна другая регистрация или не нужна корзина в оформлении — меняется список трейтов.

```php
class BeeralexSaleOrderAjax extends SaleOrderAjax
{
    use ApiCheckout;  use ProvidesCheckoutBuilders;
    use FillsOrderPropsFromUser;  use ValidatesOrderBeforeSave;
    use BasketActions;  use CouponActions;  use ResolvesLocation;
    use RegistersUser;

    protected function prepareResultArray() { ... }
}
```

## Трейты (`Traits/`)

| Трейт | Что делает | Действия `soa-action` | Требует |
|---|---|---|---|
| `ApiCheckout` | Основа: ответ через `ApiResult`, завершение ответа исключением вместо `die()`, загрузка трейтов, реестр действий, помощники | | |
| `ProvidesCheckoutBuilders` | Фабрики билдеров, `createOrder` с запоминанием доставок, ответ «заказ целиком» `respondWithOrder()` | `refreshOrderAjax` | `ApiCheckout` |
| `BasketActions` | Корзина в оформлении, ответ — пересчитанный заказ | `basketAdd`, `basketUpdate`, `basketRemove`, `basketClear` | + `ProvidesCheckoutBuilders` |
| `CouponActions` | Промокод, ответ — пересчитанный заказ | `couponApply`, `couponRemove` | + `ProvidesCheckoutBuilders` |
| `ResolvesLocation` | Этап создания заказа: выбранная локация → код локации Bitrix и свойства заказа до расчёта доставок (не действие) | | модуль `beeralex.catalog` |
| `RegistersUser` | Регистрация покупателя через `beeralex.user` | | модуль `beeralex.user` |
| `FillsOrderPropsFromUser` | Имя, фамилия, email, телефон, ФИО из профиля в пустые свойства заказа | | модуль `beeralex.user` |
| `ValidatesOrderBeforeSave` | Проверка перед сохранением: выбраны доставка и оплата | | |

`ApiCheckout` нужен всегда. Остальные независимы: действий корзины и купона в оформлении нет — уберите
`BasketActions` и `CouponActions`, роуты для них станут пустыми.

## Как это работает

- **Загрузка по соглашению.** `ApiCheckout::executeComponent()` находит все трейты класса (и родителей) и для
  каждого вызывает `boot<ИмяТрейта>()`, если он есть. В нём трейт регистрирует свои действия
  (`registerCheckoutActions`), события и модули (`Loader::requireModule`). Подключил трейт — всё подцепилось.
- **Свои действия.** Метод `<имя>Action()` + регистрация в boot. Они вызываются напрямую
  (`prepareAction`/`doAction` в `ApiCheckout`), независимо от того, какие действия знает штатный диспетчер.
- **Ответ.** `showAjaxAnswer()` пишет данные или ошибку в `ApiResult` и бросает `CheckoutResponseSent` — это
  замена `die()`. Исключение перехватывается в `executeComponent()`. Не вызывайте `showAjaxAnswer` внутри
  `try { } catch (\Throwable)`: используйте `attempt()` или `abortWithError()` вне `try`.
- **Ошибки.** `abortWithError($text, $code)`, `abortWithResult($result, $запасной_текст)`,
  `attempt(callable, $текст)` — исключение превращается в ответ, детали уходят в лог, клиенту — общий текст.

## Эндпоинты (`CheckoutController`)

Все изменяющие запросы — **POST**: штатный компонент читает выбор доставки, оплаты, тип плательщика и профиль
из запроса только при POST (`makeUserResultArray`), поэтому DELETE потерял бы выбор клиента. Клиент присылает
вместе с параметрами действия обычную форму оформления (как в `refresh`), чтобы заказ пересчитался с его выбором.

| Путь | Параметры |
|---|---|
| `POST /checkout/basket/add/{offerId}` | `quantity` (1) |
| `POST /checkout/basket/update/{offerId}` | `quantity` ≥ 1 |
| `POST /checkout/basket/remove/{offerId}` | |
| `POST /checkout/basket/clear` | |
| `POST /checkout/coupon/apply` | `coupon` |
| `POST /checkout/coupon/remove` | |

В штатном компоненте тоже есть `enterCoupon` и `removeCoupon`. `couponApply`/`couponRemove` отличаются: ошибка
приходит ошибкой `ApiResult` с текстом (штатный `enterCoupon` при неудаче отдаёт саму строку купона), купон один
(`CouponsService`), cookie `cart_coupon` обновляется как в `BasketController`.

## Контракт ответов (`data.page`)

`ApiCheckout::normalizeAnswer()` приводит штатные ответы к одному виду, ошибки уходят в `errors` (статус error):

| Ключ | Когда |
|---|---|
| `checkout` | состояние заказа (`JS_DATA`): get, refresh, действия корзины и купона; `null`, если корзина опустела |
| `isBasketEmpty` | вместе с `checkout: null` |
| `redirectUrl`, `orderId` | заказ создан |
| `blockErrors`, `blockWarnings` | сообщения штатного компонента по блокам (`REGION`, `DELIVERY`, `PAY_SYSTEM`, ...) |

Ошибки сохранения штатного формата (`order.ERROR[блок][]`) превращаются в `errors` с кодом блока.

## Этап локации (`ResolvesLocation`)

Это не действие, а шаг в начале `createOrder()` на каждом запросе. Клиент присылает рядом с формой:

```
location[address]      полный адрес (unrestrictedValue подсказки beeralex:location), обязателен
location[city], location[cityGuid], location[postalCode], location[countryCode]   необязательны
```

`CheckoutLocationResolver` определяет код локации Bitrix (запоминает результат в пределах запроса, между запросами
кеширует сам резолвер) и кладёт в запрос `ORDER_PROP_<ID>`: код — в `LOCATION`, остальное по
`locationPropertyMap()`. Дальше штатный компонент читает их как ввод пользователя, заказ создаётся с найденной
локацией, доставки считаются для неё в этом же запросе. Если локацию определить не удалось, в `blockErrors.REGION`
появляется ошибка и сохранение заказа блокируется. Заодно ставится `location_type=code` (если клиент не передал):
без него штатный компонент принимает код локации за её ID.

## Свой трейт

```php
trait SendsOrderToCrm
{
    protected function bootSendsOrderToCrm(): void
    {
        $this->registerCheckoutActions(['crmSync']);
    }

    protected function crmSyncAction(): void
    {
        $id = $this->requestInt('orderId');
        $result = $this->attempt(fn() => service(CrmService::class)->sync($id), 'CRM недоступна', 'crm');
        $this->showAjaxAnswer(['synced' => $result]);
    }
}
```

Подключить в компоненте `use SendsOrderToCrm;`, открыть действие в `CheckoutController` через
`runOrderAction('crmSync', ['orderId' => $orderId])` и POST-роутом.

## Что сверено со штатным `SaleOrderAjax`

Трейты сверены с исходником штатного класса: `prepareAction()` и `doAction()` на месте (штатный диспетчер вызывает
любой `<действие>Action`), `showAjaxAnswer()` заканчивается `die()` (его заменяет `CheckoutResponseSent`),
значения свойств читаются из `$this->request` в `getPropertyValuesFromRequest()`, имён, совпадающих с методами
трейтов, в штатном классе нет. Учтено: `makeUserResultArray()` читает выбор клиента только при POST; код локации
без `location_type=code` считается ID; `autoRegisterUser()` вызывает регистрацию до `createOrder()`, поэтому
`$this->order` на этом шаге пуст.

Остаётся проверить на проекте: `POST /checkout/basket/add/<id>` с товаром, затем `POST /checkout/coupon/apply` и
`POST /checkout/refresh` с `location[address]`.
