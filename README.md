## Запуск worker'а (production: systemd / supervisor)
bin/console messenger:consume geolocation --workers=3 --time-limit=3600

### После этого в cron можно поставить одну строку:
* * * * * bin/console queues:run --no-interaction >> var/log/queues.log 2>&1

MESSENGER_CRON_TRANSPORTS=email,cart,tracking

## Загружаем фикстуры:
bin/console doctrine:fixtures:load

## Обновляем схему БД (миграции в проекте не используются, каталог migrations пуст):
bin/console doctrine:schema:update --force

После добавления сущности App\Entity\Testimonial (таблица testimonials)
эта команда создаст таблицу с полями name, content, rating, status,
customer_id (SET NULL при удалении покупателя), created_at, updated_at.

После добавления поля App\Entity\Customer::created_at (дата регистрации)
эта команда добавит колонку created_at (DATETIME_IMMUTABLE, nullable, индекс)
в таблицу customers. Колонка нужна счётчикам админского дашборда:
App\Repository\CustomerRepository::countSince() фильтрует по c.created_at,
поэтому без неё карточки «Регистрации» падают с ошибкой ORM.

После добавления индекса к App\Entity\Visitor::created_at эта команда создаст
индекс на колонке created_at в таблице visitors. Все счётчики дашборда
(App\Repository\VisitorRepository: countVisits(), countUniqueVisitors(),
countVisitsByDay(), countUniqueVisitorsByDay()) фильтруют по v.created_at —
без индекса каждый запрос карточек сканирует всю таблицу посетителей.

Для счётчиков заказов (App\Repository\OrderRepository: countOrders(), sumTotal())
колонка orders.created_at тоже должна быть проиндексирована. В сущности это одна строка:

    // src/Entity/Order.php — поле $created_at
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, index: true)]

после чего doctrine:schema:update --force создаст индекс. Запросы дашборда
фильтруют заказы по o.created_at и исключают статус CANCELLED (отменённые заказы
не входят ни в количество заказов, ни в сумму продаж).

Карточка «Товары» (App\Repository\ProductRepository::recentForDashboard) сортирует активные
товары по p.created_at DESC, id DESC — колонка products.created_at тоже проиндексирована
(в сущности та же строка index: true), после чего doctrine:schema:update --force создаст индекс.
Мягко удалённые товары исключаются явным условием deleted_at IS NULL: слушатель и SQL-фильтр
Gedmo SoftDeleteable в проекте не зарегистрированы (в config/services.yaml только Sluggable
и Timestampable), без условия ProductService::delete() оставит «удалённый» товар в карточке —
его status продолжает быть true.

### Backfill дат регистраций для существующих покупателей
Существующие покупатели останутся с created_at = NULL и не попадут ни в один
показатель текущего месяца. Дату можно проставить по самому раннему заказу
покупателя (связь order_customer.order_id -> orders.created_at):

    UPDATE customers c
    SET created_at = (
        SELECT MIN(o.created_at)
        FROM order_customer oc JOIN orders o ON o.id = oc.order_id
        WHERE oc.customer_id = c.id
    )
    WHERE c.created_at IS NULL
      AND EXISTS (SELECT 1 FROM order_customer oc JOIN orders o ON o.id = oc.order_id
                  WHERE oc.customer_id = c.id);

Покупатели без заказов (регистрация до появления колонки, заказов не было) останутся
с NULL — их дату проставляют вручную; такие строки учитываются только total-счётчиком
countAll() за всё время.

Дата registration/visit/order проставляется Gedmo Timestampable (слушатель
Gedmo\Timestampable\TimestampableListener зарегистрирован в config/services.yaml).
Граница «текущего месяца» в DashboardService строится по таймзоне APP_TIMEZONE
(Asia/Yekaterinburg), которую Kernel применяет при boot, — она совпадает с таймзоной
создаваемых значений created_at. В тестовой среде (.env.test) APP_TIMEZONE не задан,
поэтому functional-тесты задают created_at у сущностей явно.

## Графики дашборда (ApexCharts)
ApexCharts подключается через importmap, файла js/admin/apexcharts.min.js в проекте нет:

    composer require --importmap apexcharts   # или importmap:require apexcharts
    bin/console importmap:install

## Баннеры (система баннеров)
После добавления сущностей App\Entity\Banner и App\Entity\BannerImage
bin/console doctrine:schema:update --force создаст две таблицы:

    banners: title, placement ('home'|'category'), status, created_at (индекс),
             updated_at, banner_category_id (ManyToOne Category, SET NULL)
    banner_images: image (NOT NULL), description (NULL), link (NULL),
                   banner_id (NOT NULL, CASCADE при удалении баннера)

Колонка banners.created_at проиндексирована: витрина (BannerRepository::activeSnapshot)
сортирует активные баннеры по b.created_at DESC, id DESC — без индекса каждый снимок
сканирует всю таблицу.

Ссылка картинки (banner_images.link) — путь сайта («/…») или полный http(s)-адрес;
пустая ссылка = картинка без href. Внутренний путь нормализуется сеттером
(BannerImage::setLink) к виду «/category/…», внешние адреса сохраняются как есть.
Валидация (BannerImage::validateLink, class-level Assert\Callback) запрещает javascript:
и data:, переносы строк и кавычки — значение попадает в атрибут href карусели.

Снимок активных баннеров витрины кэшируется тегированным redis-пулом
tag_aware_redis_pool (config/packages/cache.yaml), тег BannerRepository::TAG_ACTIVE.
Инвалидируется BannerService при create/update/delete. Без Redis (REDIS_URL) ни dev,
ни тестовые functional-тесты баннеров не проходят: пул обязателен.

## Виджеты главной (Новинка / Хит продаж / Акция)
После добавления сущности App\Entity\WidgetProduct
bin/console doctrine:schema:update --force создаст таблицу:

    widget_products: type ('new'|'bestseller'|'promo'), position (default 100, индекс),
                     status, created_at (индекс), updated_at,
                     widget_product_id (ManyToOne Product, SET NULL при удалении товара)

Совместный индекс idx_widget_products_type_status (type + status) обязателен:
снимок витрины фильтрует w.status = true и группирует по типу, лимит 10 считается
по тем же колонкам (WidgetProductRepository::countActiveExcluding).
Колонка position проиндексирована: снимок сортирует активные записи по position ASC, id ASC.

Три виджета задаются из админки (/admin/widgets, пункт меню «Виджеты главной»):
тип виджета, товар, позиция, статус. Лимит MAX_ACTIVE = 10 активных записей одного типа
и запрет дубля товара проверяет App\Validator\WidgetLimit (WidgetLimitValidator считает
по БД через WidgetProductRepository). Ограничение применяется только к активной записи
с выбранным товаром; позиция вне диапазона 1..100 сбрасывается сервисом на дефолт.

Снимок активных виджетов витрины кэшируется тем же тегированным redis-пулом
tag_aware_redis_pool (config/packages/cache.yaml), ключ widgetsActiveSnapshot,
тег WidgetProductRepository::TAG_ACTIVE. Один снимок обслуживает все три блока главной:
витрина читает WidgetProductRepository::homeNew()/homeBestsellers()/homePromos(),
сортировка position ASC, id ASC, записи без товара и мягко удалённые товары отсеиваются
в запросе (p.status = true, p.deleted_at IS NULL — слушатель SoftDeleteable не зарегистрирован).
Инвалидируется WidgetProductService при create/update/delete. Без Redis (REDIS_URL)
ни dev, ни functional-тесты виджетов не проходят: пул обязателен, как и в баннерах.

Страница товара: App\Controller\ProductController (GET /product/{slug}, app_product_show)
показывает только активный товар (p.status = true, p.deleted_at IS NULL — слушатель
SoftDeleteable не зарегистрирован). Карточки виджетов главной ссылаются на app_product_show
по slug; товар без slug показывается без ссылки.

Тесты: unit — Entity (маппинг типов/лимит), Validator (WidgetLimitValidator),
Service/Admin (CRUD + инвалидация тега); functional — tests/Functional/Admin/WidgetsControllerTest.php
(доступ ROLE_ADMIN, лимит 10, дубль товара, инвалидация снимка). Functional-тестам нужны
тестовая БД и Redis; перед каждым тестом тег снимается вручную, потому что Redis живёт
между тестами, а DAMA откатывает только БД.

## Виджет меню категорий (base.html.twig)
Виджет подключён в templates/layouts/base.html.twig блоком `category_menu` (list-group / list-group-item,
стили не менялись). Страница переопределяет блок, если меню нужно в сайдбаре; контроллерам
категорию передавать не нужно — активную ветку определяет сервис по текущему Request.

Данные читает App\Repository\CategoryRepository::homeMenu(): одним запросом (`c.id, c.title, c.slug,
IDENTITY(c.parent)`) выбираются активные категории (`c.status = true`), дерево собирается на PHP
(корни — parent IS NULL). Сортировка `title ASC, id ASC`: колонки position/sort у Category нет, порядок
задаёт админский список. Мягкого удаления у категорий тоже нет (deleted_at отсутствует, слушатель
SoftDeleteable не зарегистрирован) — единственный фильтр status. Подкатегория неактивного родителя
поднимается в корни; циклическая родословная в данных обрывается проверкой пути.

Снимок кэшируется тем же тегированным пулом tag_aware_redis_pool (config/packages/cache.yaml),
ключ categoriesHomeMenu, тег CategoryRepository::TAG_TREE ('categoriesTreeList'). Тот же тег уже
использует findChoicesForFilter() и инвалидирует App\Service\Admin\CategoryService при
create/update/delete, поэтому меню обновляется автоматически — отдельной инвалидации не добавляли.
Без Redis (REDIS_URL) ни dev, ни functional-тесты меню не проходят: пул обязателен, как в баннерах
и виджетах товаров.

Плоский список пунктов строит App\Service\CategoryMenuBuilder: на главной — только корни без active;
на /category/{slug} активный пункт получает active, а подкатегории активной ветки дописываются ниже
родителя с текстовым отступом (`&nbsp;&nbsp;&nbsp;- Название`), как в эталонном списке OpenCart. Текущая
категория определяется по маршруту app_category_show и параметру slug; вне этого маршрута active
не проставляется. Пункт — App\Model\CategoryMenuItem (label, url, depth, active); категория без slug
(ручная правка в БД) рендерится span.list-group-item без ссылки.

Twig-расширение App\Extension\CategoryMenuExtension регистрируется autoconfigure'ом:
`render_category_menu()` — готовый HTML templates/categories/_menu.html.twig,
`category_menu_items()` — список пунктов для инклюла с переменными.

Тесты: unit — tests/Unit/Service/CategoryMenuBuilderTest.php (корни, раскрытие активной ветки,
active, depth, slug из Request, отсутствие ссылки); functional — tests/Functional/CategoryMenuTest.php
(рендер list-group на главной и странице категории, инвалидация снимка удалением категории).
Functional-тестам нужны тестовая БД и Redis; перед каждым тестом тег TAG_TREE снимается вручную,
потому что Redis живёт между тестами, а DAMA откатывает только БД.

## Админка визитов (только чтение)
App\Controller\Admin\VisitorsController имеет только index (маршруты / и /page/{page}).
Создания/редактирования/удаления нет: визиты пишет App\EventSubscriber\VisitorTrackingSubscriber.
Фильтры: ID, IP (точное совпадение, v.ip проиндексирован — LIKE не использует индекс),
страна/город (LIKE), период date_from/date_to. Граница date_to в репозитории эксклюзивна
(created_at < :to), форма показывает включительный день на сутки раньше.

## Запуск manticore
wsl
sudo systemctl start manticore

curl http://127.0.0.1:9308
