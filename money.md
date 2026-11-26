# Интеграция оплаты: ЮKassa (ЮMoney)

## 1. Что именно подключать

Продукт для приёмa платежей в интернет-магазине называется **ЮKassa** (`yookassa.ru`, API `https://api.yookassa.ru/v3/`).
«ЮMoney» — кошелёк/бренд; один из способов оплаты внутри ЮKassa. Магазину нужен именно **ЮKassa**.

Старая интеграция в `old/sexcabinet.ru/catalog/model/payment/yoomoney/` использовала официальный SDK `YooKassa\Client` и виджет `https://yookassa.ru/checkout-ui/v2.js` (confirmation_token). Этот путь подтверждён как рабочий референс.

**Рекомендуемый минимальный путь:**
1. Официальный пакет `yoomoney/yookassa-sdk-php` (он закрывает Basic-auth, подпись запросов, Idempotency-Key, модели).
2. Тип подтверждения `redirect` — пользователь уходит на страницу ЮKassa, возвращается по `return_url`. JS-виджет не обязателен.
3. HTTP-уведомления (webhook) — источник правды об оплате. Возврат пользователя сам по себе статус оплаты не подтверждает.

План Б, если SDK конфликтуует с PHP 8.5/Symfony 8.1: собственный тонкий клиент на `HttpClientInterface` (паттерн `App\Service\HttpIpGeolocationService`) + `hash_hmac` для уведомлений.

---

## 2. Текущее состояние проекта (важно)

Оформление заказа (`checkout`) ещё **не реализовано**:
- `src/Controller/Profile/OrderController.php` — заглушка.
- `src/Service/CartService.php` — корзина есть (сессия + Redis-зеркало).
- `src/Entity/Order.php` — каркас заказа готов:
  - `number`, `cart_uuid` (защита от двойного оформления),
  - `payment_id` → `App\Entity\Payment`,
  - `payment_name`, `payment_status` (`App\Enum\PaymentStatus`),
  - `payment_ref` (поле уже есть — в него пишем id платежа ЮKassa),
  - `paid_at`, переходы `PAYMENT_STATUS_TRANSITIONS`.
- Цены хранятся **в копейках** (`Product::getPrice()`), ЮKassa требует рубли — конвертация `cents / 100`.

**Порядок работ:** сначала базовый checkout (создание Order из Cart), затем платёжный шлюз.

---

## 3. Слой архитектуры по deptrac.yaml

`deptrac.yaml` фиксирует слои: Controller → Service/Entity/Dto; Service → Repository/Entity/Dto/Form/Model; Entity → Repository. Vendor-SDK вне слоёв, зависимостей не нарушает.

Новые классы:

```
src/Service/Payments/YooKassaClient.php
src/Service/Payments/PaymentCheckoutService.php
src/Service/Payments/PaymentNotificationService.php
src/Service/Payments/PaymentStatusMapper.php
src/Service/Payments/YooKassaSignatureVerifier.php
src/Dto/PaymentResult.php               # readonly DTO
src/Dto/CheckoutData.php                # readonly DTO
src/Form/CheckoutType.php
src/Controller/Checkout/CheckoutController.php
src/Controller/Payments/YooKassaNotificationController.php
```

Правила:
- Контроллер тонкий: Request → DTO/Form → Service → Response.
- Вся логика ЮKassa — только в `App\Service\Payments\*`.
- Webhook-контроллер не делает бизнес-решений, только вызывает сервис.

---

## 4. Composer и env

```bash
composer require yoomoney/yookassa-sdk-php
```

`.env.local` (секреты не коммитить; `.gitignore` уже игнорирует `.env*`):

```dotenv
###> app/yookassa ###
YOOKASSA_SHOP_ID=1234567
YOOKASSA_SECRET=live_secret_из_личного_кабинета
YOOKASSA_NOTIFICATION_URL=https://adameva.local/payments/yookassa/notification
YOOKASSA_RETURN_URL=https://adameva.local/checkout/success
YOOKASSA_CURRENCY=RUB                    # можно reuse SEO_CURRENCY, но платёж настраивается отдельно
YOOKASSA_CAPTURE=true                    # true = сразу списание; false = авторизация + capture из админки
###< app/yookassa ###
```

Тестовый режим: SDK 2.6.0 **не имеет флага test mode** — тестовый контур ЮKassa определяется только отдельными тестовыми shop_id/secret из личного кабинета; они возвращают фиктивные ответы, реальные деньги не списываются. Поэтому в `.env.test` — фиктивные значения, functional-тесты webhook строят подпись сами. Параметр `$testMode` в сервис не передавать.

`config/services.yaml` — по образцу `SeoMetaBuilder`:

```yaml
parameters:
    app.payments.currency_default: 'RUB'
    app.payments.currency: '%env(default:app.payments.currency_default:YOOKASSA_CURRENCY)%'

services:
    App\Service\Payments\YooKassaClient:
        arguments:
            $shopId: '%env(YOOKASSA_SHOP_ID)%'
            $secret: '%env(YOOKASSA_SECRET)%'
            $currency: '%app.payments.currency%'
            $capture: '%bool:env(YOOKASSA_CAPTURE)%'
            $returnUrl: '%env(YOOKASSA_RETURN_URL)%'

    App\Service\Payments\YooKassaSignatureVerifier:
        arguments:
            $secret: '%env(YOOKASSA_SECRET)%'
```

Секреты не давать через `default:` дефолт — если их нет, сервис должен падать явно при попытке платёжа, а не молча работать «в пустоту».

---

## 5. Минимальные правки сущностей

### `App\Entity\Payment` (справочник методов)

Добавить код метода оплаты, чтобы отличать ЮKassa от будущих провайдеров:

```php
#[ORM\Column(length: 32, nullable: true, options: ['default' => null])]
private ?string $code = null;   // 'yookassa'
```

Геттер/сеттер по стилю существующих полей (`getTitle()`/`setTitle()`).

`src/Repository/PaymentRepository.php`:

```php
public function findByCode(string $code): ?Payment
{
    return $this->findOneBy(['code' => $code, 'status' => true]);
}
```

Фикстура `src/DataFixtures/PaymentFixtures.php` (по образцу `DeliveryFixtures`): метод «Картой / ЮKassa», code `yookassa`, status true.

### `App\Entity\Order`

`payment_ref` уже есть без индекса (Order.php:72). Webhook ищет заказ по id платежа — добавить `index: true` к колонке. После правки выполнить `bin/console doctrine:schema:update --force`.

```php
#[ORM\Column(length: 255, nullable: true, index: true, options: ['default' => null])]
private ?string $payment_ref = null;
```

В сущности переходы статусов оплаты объявлены **private** (`private const array PAYMENT_STATUS_TRANSITIONS`, Order.php:31) — платёжный сервис не получит к ним доступ. Паттерн проекта держит логику переходов внутри сущности, поэтому добавить в Order публичный метод (сервис вызывает только его, прямой `setPaymentStatus()` для платёжного потока не использовать):

```php
    /** Разрешён ли переход payment_status из текущего статуса в новый. */
    public function canTransitionPaymentStatus(string $newStatus): bool
    {
        return in_array($newStatus, self::PAYMENT_STATUS_TRANSITIONS[$this->payment_status] ?? [], true);
    }

    /** Идемпотентный переход; false — переход запрещён текущим статусом. */
    public function applyPaymentStatus(PaymentStatus $status): bool
    {
        if (!$this->canTransitionPaymentStatus($status->value)) {
            return false;
        }

        $this->payment_status = $status->value;

        if ($status === PaymentStatus::PAID && $this->paid_at === null) {
            $this->paid_at = new \DateTimeImmutable();
        }

        return true;
    }
```

`src/Repository/OrderRepository.php`:

```php
public function findOneByPaymentRef(string $ref): ?Order
{
    return $this->findOneBy(['payment_ref' => $ref]);
}
```

---

## 6. Маппинг статусов ЮKassa → PaymentStatus

Реальные статусы платежа API ЮKassa v3 (подтверждено SDK `old/.../Model/PaymentStatus.php`) — ровно четыре: `pending`, `waiting_for_capture`, `succeeded`, `canceled`. Статусов `processing`/`failed` в API нет; они существуют только в нашем enum как внутренние состояния.

| ЮKassa            | PaymentStatus | Событие webhook        | Действие в Order |
|-------------------|---------------|------------------------|------------------|
| `pending`         | PENDING       | —                      | ничего |
| `waiting_for_capture` | PROCESSING  | payment.waiting_for_capture | нужен capture из админки (при capture=true не встречается) |
| `succeeded`       | PAID          | payment.succeeded      | `paid_at = now()`, заказ NEW→PROCESSING |
| `canceled`        | FAILED        | payment.canceled       | ничего |

Маппинг покрывает все четыре значения; неизвестный статус (будущие версии API) → фиксированный fallback PENDING + log warning.

Маппер `App\Service\Payments\PaymentStatusMapper::toPaymentStatus(string $yooStatus): PaymentStatus` — чистая функция, unit-тест обязателен.

Константа переходов в Order — private, поэтому сервис применяет статус только через `Order::applyPaymentStatus()` (см. раздел 5). Если webhook принёс статус, запрещённый текущим (например, повторный `succeeded` после PAID), метод вернёт false и сервис идемпотентно отвечает 200 без изменений, не бросая исключение.

---

## 7. Создание платежа (checkout)

Контейнер платёжного запроса (`YooKassaClient::createPayment(Order $order): PaymentResult`):

- Basic-auth: SDK `YooKassa\Client::setAuth($shopId, $secret)` (подтверждено `old/.../lib/Client/BaseClient.php:172`).
- SDK `createPayment($payment, $idempotenceKey)` (Client.php:210): если ключ не передан, SDK подставит случайный UUID — **ключ передавать явно**, иначе повторный клик создаст второй платёж. Значение = `order.number`.
- **Доказательство из боевых данных** (`old/u0281429_sexec.sql/...oc_yoomoney_payment.sql`): на один `order_id` записано несколько платежей (заказы 2722/2723 — два pending; 3029–3031 — три pending; 3160/3161) — старая интеграция страдала от дублей при повторных кликах. Ключ идемпотентности обязателен. Таблица также подтверждает формат: `payment_id char(36)` (UUID), amount `decimal(11,2)` рубли/RUB, статусы ровно 4 значения.
- Тело запроса (SDK PaymentRequest):
  - amount: рубли строкой (`"12990.00"`), currency RUB — сериализатор SDK берёт `$request->getAmount()->getValue()`;
  - capture: из env;
  - confirmation: `type=redirect`, `return_url=%env(YOOKASSA_RETURN_URL)%`; без payment_method_data/`payment_token` в ответе приходит `confirmation_url` — ссылка выбора способа оплаты на стороне ЮKassa (документировано в комментарии Client.php:184);
  - **ответ 202** (`ResponseProcessingException`) SDK бросает как исключение; у клиента есть встроенные retry-attempts (`$attempts`, таймаут). Обработка обязательна.
  - description: `Заказ {number}`;
  - metadata: `{ order_number, order_id }` — для ручных разборов.
- Ответ: сохранить `payment_ref = payment.id`; статус по мапперу.
- Для redirect: `confirmation.redirect_url` → RedirectResponse пользователю. Для widget: `confirmation.confirmation_token` →Twig-виджет.

Поведение контроллера `CheckoutController::pay`:
1. Создать/найти Order из корзины (сервис checkout).
2. Если `payment_ref` уже заполнен — переиспользовать существующий платёж (GET по id), не создавать второй.
3. Редирект на ЮKassa.

`PaymentResult` readonly-DTO (паттерн DTO проекта):

```php
final readonly class PaymentResult
{
    public function __construct(
        public string $paymentId,
        public PaymentStatus $status,
        public ?string $redirectUrl,
        public ?string $confirmationToken,
    ) {}
}
```

---

## 8. Webhook HTTP-уведомлений

Маршрут: `POST /payments/yookassa/notification`.

**security.yaml — обязательно!** Webhook не должен попадать под firewall `client` (`^/profile`). Добавить явный firewall до access_control:

```yaml
firewalls:
    payments:
        pattern: ^/payments/
        security: false
```

Проверка webhook по порядку:
1. Метод POST; Content-Type application/json; тело — raw bytes (не декодировать заранее для подписи).
2. `X-Auth-Signature` = base64(HMAC-SHA256(secret, raw_body)) — ключ HMAC это секрет, сообщение это тело запроса байтами. Реализация: `base64_encode(hash_hmac('sha256', $rawBody, $secret, true))`. Сверка строго `hash_equals(вычисленная, полученная)`. Несовпадение → 401.
3. Проверить `event.object.shop_id` (в теле уведомления есть `event`, `object`, `type`) равен нашему shop_id. Чужое уведомление невозможно: подпись сверяется нашим секретом, поэтому поддельный shop_id не пройдёт шаг 2; проверка shop_id — вторая линия защиты. Ответ 401.
4. Найти Order по `object.id` → `payment_ref`. Не найден → 200 (ЮKassa не должен повторять нам бессмысленно) + log warning.
5. Применить статус через маппер и transitions; записать `paid_at` при PAID.
6. Ответ 200 за < 10 секунд. Тяжёлые действия (письма, списание складов) — отдельный messenger-транспорт `payments` по образцу `email` в config/packages/messenger.yaml (dsn из MESSENGER_TRANSPORT_DSN, stream: 'payments', routing для App\Message\PaymentPaidMessage).

7. symfony/rate-limiter подключён в composer, конфигурации нет. Для webhook добавить лимитер (`framework.rate_limiter`), чтобы спам-запросы не грузили БД; лимитер на путь, не на IP, если ЮKassa шлёт с нескольких адресов.

События webhook (подтверждено SDK `Model/NotificationEventType.php`) — для нас нужны ровно три: `payment.waiting_for_capture`, `payment.succeeded`, `payment.canceled`. Остальные (`refund.succeeded`, `deal.closed`, `payout.*`) не подписываем.

Регистрация webhook: SDK имеет `addWebhook/removeWebhook/list` (Client.php:595–677), но в комментарии SDK регистрация привязана к OAuth-токenu. Проще зарегистрировать URL в личном кабинете ЮKassa. Подпись уведомлений приходит через `X-Auth-Signature` с секретом магазина — наш путь не требует OAuth.

**Тестовый режим и polling:** тестовый контур ЮKassa отвечает фиктивными данными на API, HTTP-уведомления в тестовом контуре не доставляются. Поэтому предусмотреть опрос статуса: на success-странице (кнопка/auto) GET-эндпоинт вызывает `YooKassaClient::getPaymentInfo($order->getPaymentRef())` (SDK требует UUID длиной 36 симв.) и применяет статус через `applyPaymentStatus()`. Опрос идемпотентен по той же логике переходов; webhook остаётся источником правды для боевого режима.

Логировать: payment_id, order_number, event, old→new status. Секрет/подпись в логи не писать.

---

## 9. Возврат пользователя (return_url)

`GET /checkout/success?payment_id=...` — публичная страница «спасибо»:
- Показывать номер заказа и текущий статус оплаты из БД.
- Статус на этой странице **не** менять автоматически по факту возврата: платёж мог быть оплачен и webhook ещё не пришёл, или пользователь вернулся без оплаты.
- Опрос статуса (по разделу 8): AJAX-эндпоинт `GET /checkout/status/{order_number}` вызывает `getPaymentInfo()` для UUID из `payment_ref`, применяет статус через `applyPaymentStatus()` (идемпотентно), возвращает текущий статус из БД. Это единственный случай, когда страница обращается к ЮKassa; сам переход на success ничего не меняет.

Гостевой checkout: success доступен PUBLIC_ACCESS; для авторизованных есть `/profile` (там заказ виден в списке).

---

## 10. Формы и шаблоны

- `App\Form\CheckoutType`: ФИО, e-mail, телефон, доставка (EntityType из `Delivery` status=true), оплата (EntityType из `Payment` status=true), комментарий. По образцу форм проекта (`ProductType`) с Assert-валидацией.
- Шаблоны: `templates/checkout/index.html.twig`, `templates/checkout/success.html.twig`, наследуют `layouts/base.html.twig`.
- Виджет EPL (если решим): `<script src="https://yookassa.ru/checkout-ui/v2.js">` + container div — точный рабочий пример в `old/sexcabinet.ru/catalog/view/theme/default/template/payment/yoomoney/kassa_form.tpl` (строки 109–218). Для importmap это внешний скрипт; минимальный redirect-вариант JS не требует.

---

## 11. Тесты

По паттернам tests/ (unit + functional, DAMA doctrine test bundle):

1. `tests/Unit/Service/Payments/PaymentStatusMapperTest.php` — все статусы ЮKassa → enum; неизвестный статус.
2. `tests/Unit/Service/Payments/YooKassaSignatureVerifierTest.php` — известная пара body+secret → подпись; hash_equals; поддельная подпись отклоняется.
3. `tests/Form/CheckoutTypeTest.php` — поля, валидация (по образцу `ProductTypeTest`).
4. `tests/Functional/Payments/YooKassaNotificationControllerTest.php`:
   - корректная подпись + существующий заказ → 200, заказ стал PAID, paid_at заполнен;
   - неверная подпись → 401, заказ не изменён;
   - повтор того же succeeded → 200, без двойных записей;
   - чужой shop_id → 401/200 без изменений (по выбранной политике);
   - webhook доступен без логина (firewall security: false).
5. `tests/Unit/Service/Payments/PaymentCheckoutServiceTest.php` — копейки→рубли (`1299000` → `"12990.00"`), idempotency-key = номер заказа, пустая корзина → отказ.

Mock ЮKassa: unit-тесты через интерфейс-обёртку над SDK (реальный SDK не вызывать); functional-тесты webhook строят подпись сами (`hash_hmac`).

---

## 12. Чек-лист внедрения (по порядку)

1. `composer require yoomoney/yookassa-sdk-php`; проверить совместимость с PHP 8.5 (иначе план Б на HttpClient).
2. `.env.local`: shop_id, secret (для dev — тестовые из личного кабинета), notification_url, return_url, currency, capture.
3. `Payment::$code` + fixture ЮKassa; `Order::$payment_ref` index; `doctrine:schema:update --force`.
4. `PaymentStatusMapper` + тесты маппинга.
5. `YooKassaSignatureVerifier` + тест подписи.
6. `YooKassaClient` (create/get payment) — только в Service-слое.
7. Checkout: форма + сервис создания Order из CartService (number, cart_uuid, totals, delivery_price).
8. `CheckoutController::pay` → PaymentCheckoutService → redirect на ЮKassa.
9. Webhook-контроллер + firewall `^/payments/ security: false`; проверка подписи, shop_id, идемпотентность.
10. Страница success; в админке OrdersController badge статуса оплаты уже есть (`_payment_status_badge.html.twig`).
11. Зарегистрировать HTTP-уведомления в личном кабинете ЮKassa (event `payment.succeeded`, `payment.canceled`, при capture=false — `payment.waiting_for_capture`), URL = YOOKASSA_NOTIFICATION_URL. Для dev-окружения (`adameva.local`) нужен публичный HTTPS-tunnel, ЮKassa шлёт уведомления только на доступный извне URL. Проверить боевыми тестовыми платежами + polling через success-страницу.
12. Возврат (refunds) — POST `/v3/payments/{id}/refunds`, позже через админку; переход PAID→REFUNDED уже разрешён в transitions.

## 13. Чего НЕ делать

- Не считать «пользователь вернулся на сайт» = «оплата прошла».
- Не создавать платёж при каждом клике без Idempotency-Key.
- Не принимать webhook под firewall профиля/админки.
- Не декодировать тело webhook перед сверкой подписи — подпись считается по raw bytes.
- Не писать секреты в `.env`, README, фикстуры, логи.
- Не менять статус оплаты прямым сеттером `setPaymentStatus()` без проверки переходов через `applyPaymentStatus()`.
- Не коммитить YOOKASSA_SECRET: `.gitignore` уже игнорирует `.env*`; секрет только в `.env.local` (или Symfony secrets).
