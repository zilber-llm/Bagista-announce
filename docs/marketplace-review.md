# Повторная проверка Marketplace — рабочий отчёт

Дата: 17 декабря 2026. Основание: переданное задание по тикету Bagisto №715665. Исходного письма с полными формулировками каждого номера в репозитории нет; соответствие номеров ниже восстановлено из группировок в задании.

**Изменения реализованы локально. Публикация пока заблокирована решением о Composer-зависимости от корневого Bagisto.** Вариант без такой зависимости устанавливается; реальная версия хоста проверяется при загрузке. Согласие Marketplace на этот вариант ещё не получено. Никакие push, новые теги, релизы или сообщения в Bagisto не выполнялись.

## Исходное состояние и стенды

- Репозиторий скачан в пустой каталог `/path/to/extension`. Ветка `main`, исходный HEAD `32b7a66e3c7cd2acb57a2b5b6e407760f1bda6c2`, рабочая копия была чистой.
- `v1.0.0` указывает на `cc726e636877a640c5102e37db0135dc9481debe`. Отличие исходного `main` от тега: только README, 4 добавления / 3 удаления. Чужих незакоммиченных правок не было. Исправления оставлены незакоммиченными для просмотра diff.
- Чистый upstream `v2.5.1`: `b740b83719bd698c93a07c4bc1c1f21f2cc169f1`, каталог `/private/tmp/bagisto-announce-review-251`. Изменены только Composer manifest/lock для подключения локального пакета; файлы ядра и темы не редактировались.
- Обновление: отдельный каталог `/private/tmp/bagisto-announce-upgrade-251`, отдельная БД. Настоящие исходники расширения из `git archive v1.0.0` загружались отдельным Composer class loader, затем использовался текущий пакет. Vendor-зависимости общего проверенного хоста переиспользованы; `.env`, storage и БД раздельные.
- Базы: `announce_clean` для чистой установки/браузера, `announce_upgrade` для обновления/отката, `announce_feature` для Pest; дополнительно `announce_uninstall` для полного удаления на отдельной копии приложения с собственным vendor. MariaDB 13.1.2 на `127.0.0.1:13316`; файлы БД только в `/private/tmp/announce-review-db`.
- PHP 8.4.28, Laravel 13.39.0, Composer и Mailpit v1.35.1 использованы из `/private/tmp/announce-tools`. Переносимые PHP/MariaDB/OpenSSL/Mailpit проверены по опубликованным SHA-256. Homebrew не смог установить инструменты из-за прав Cellar/locks; права системного Homebrew не менялись.
- Выполнены штатные миграции и сидеры Bagisto. Созданы два синтетических демотовара: обычный и Coming Soon. Полный каталог из демонстрационного sample-pack не загружался.
- Стенд витрины: `http://127.0.0.1:18080`; Mailpit: `http://127.0.0.1:18025`, SMTP `127.0.0.1:11025`. Все письма приняты локально. Подписчики и данные заказа синтетические; рабочий NOREA не использовался.

## Внутренняя сводка работ (нумерация не из письма)

Точные номера и формулировки ревью: [Marketplace checklist](marketplace-checklist.md).

| № | Что сделано | Подтверждение / остаток |
|---|---|---|
| 1 | Атрибут создаётся через `AttributeRepository`, `is_user_defined=1`. | Чистая миграция, тест ремонта метаданных. |
| 2 | Boolean по умолчанию `0`; обычное сохранение не включает Coming Soon. | Repository/cart test и отдельный HTTP-тест штатных admin create/update с повторным сохранением. |
| 3 | Подпись атрибута во всех 23 поддерживаемых локалях. | `ComingSoonAttribute`, 23 словаря; проверены одинаковые ключи/плейсхолдеры. |
| 4 | Notify Me на странице Coming Soon и карточках каталога; Vue + `$axios`. | Браузер: отправка формы, ответ о подтверждении почты; поиск показывает Notify Me. |
| 5 | Цена, количество, Add to Cart и Buy Now убраны без ручных правок ядра/темы. Запрещены прямое добавление, выбор объявленного дочернего товара и валидация существующей корзины. | Браузер стандартной темы; HTML-тест с явно включённым Buy Now; обычный, вариант и grouped-child cart tests. |
| 6 | Валидация email/product, нормализация, уникальная пара product/email; обычные товары отвергаются. | Feature tests: корректные/ошибочные данные, массив вместо email, дубли, обычный товар. |
| 7 | Асинхронная очередь и worker описаны; mailable не создаёт вторую очередь. | `Queue::fake()`, настоящие database worker → Mailpit для подтверждения и кампании. |
| 8 | Меню регистрируется через `Config/admin-menu.php` + `mergeConfigFrom`. | Browser admin и role tests; адаптер меню сохраняет структурного родителя для отдельного leaf-разрешения. |
| 9 | Автоматический Sent выставляется после подтверждённого ответа транспорта. Отмена/ошибка не даёт ложного Sent. | Mail fake без acknowledgement, настоящий array transport, SMTP worker с отказом соединения и повтором. Ручной Sent — отдельная осознанная операция без письма. |
| 10 | Одна активная кампания: блокировка product row + уникальный nullable active product; snapshot получателей, повторы пропускают успехи. | Два параллельных PHP-процесса: создана одна кампания №25, второй отклонён. Повтор №25 не добавил писем. Partial failure/retry и terminal failure/relaunch tests; отдельная реальная SMTP-ошибка и повтор worker для кампании №26. |
| 11 | Язык приходит через middleware витрины, сохраняется у подписчика; worker использует его и восстанавливает прежний в `finally`. | Polish locale subscription test, польская отписка в HTML письма, восстановление украинской локали после успеха и исключения транспорта. |
| 12 | README и Composer согласованы: PHP `^8.4`, Laravel `^13.0`, Bagisto `>=2.5.1 <2.5.2` в metadata + runtime guard. | Composer validate; чистый 2.5.1. **Остаётся согласовать форму ограничения Bagisto с Marketplace, см. №25.** |
| 13 | ACL в `acl.php`, все прямые GET/POST маршруты под `web`/`admin`. | Guest redirect, полный администратор, разрешённая leaf-роль, отказ другой роли, DataGrid и POST Sent. |
| 14 | Contracts/Proxies/Models зарегистрированы Concord `ModuleServiceProvider`. | Все feature tests используют реальные Concord repositories; autodiscovery через Composer работает. |
| 15 | Repositories/services вместо прямого DB facade в controllers/jobs/views. | Статическая проверка; фактическое выполнение feature/integration tests. |
| 16 | Отдельная миграция чинит существующий атрибут, сохраняя ID/значения; статусы товаров не обновляет. Откат сохраняет атрибут; удаление документировано. | Реальный upgrade с v1.0.0, snapshot comparison, rollback/remigrate и повторное сравнение. Полное удаление отдельно проверено на `announce_uninstall`: SQL-экспорт, откат таблиц, явное repository-удаление атрибута, Composer remove и загрузка Bagisto; товары/статусы сохранены. |
| 17 | Явные `$fillable`; Subscriber используется; legacy `name` сохранён. FK каскадируют удаление product; orphan-проверка до изменения схемы. | Snapshot сохранил name/email/locale/notified_at; orphan preflight и cascade feature test. |
| 18 | Контроллеры наследуют базовые Admin/Shop controllers Bagisto. | Feature HTTP routes, браузер витрины/админки. |
| 19 | Отдельные Form Requests; стандартные имена `admin.marketing.announcements.*`, `shop.announce.*`. | Validation/HTTP/ACL tests, `artisan route:list`. Старые имена маршрутов заменены; URL основной админ-страницы сохранён. |
| 20 | События до/после подписки, кампании и индивидуальной отправки; список/транзакционные границы в README. | Код сервисов исполняется тестами; отдельного приложения со сторонними event listeners не подключали. |
| 21 | Kebab-case ключи конфигурации и переводов. Старый `attribute_code` читается как совместимый alias. | Проверка всех ключей переводов; описание миграции опубликованного конфига. |
| 22 | Все 23 локали, включая новые сообщения подтверждения/отписки и статусы. | Проверка паритета и плейсхолдеров. Независимая редактура носителями всех 23 языков не проводилась. |
| 23 | Double opt-in с 48-часовой signed-ссылкой, отписка во всех письмах, исключение неподтверждённых/отписавшихся, rate limits. | Feature tests; браузер перешёл по настоящим confirmation/unsubscribe ссылкам из Mailpit. |
| 24 | `x-admin::form`, DataGrid, `core()->formatDate()`, flash только в штатном layout, без inline styles; Pint по конфигу Bagisto. | Browser DataGrid и переключение Sent в обе стороны; feature Sent; Pint, syntax lint, diff check. |
| 25 | Проверена обычная Composer-установка; пакет/репозиторий не переименованы. Безопасный план исправления Bagista → Bagisto в README. | Прямой `require bagisto/bagisto` **ломает** установку без Git/root-version; рабочая альтернатива проверена. Нужен ответ Bagisto о её принятии; сам rename не выполнялся. |

## Команды и результаты

Файлы с выводом находятся в [review-evidence](review-evidence). Ниже — существенные фактически выполненные команды. PHP/Composer запускались абсолютными путями переносимых инструментов; имена баз всегда тестовые.

```bash
# Исходное состояние после clone
git status --short --branch
git diff v1.0.0 --stat
git rev-parse HEAD v1.0.0

# Чистый upstream и его зависимости
git clone --depth 1 --branch v2.5.1 https://github.com/bagisto/bagisto.git \
  /private/tmp/bagisto-announce-review-251
php composer.phar install --no-interaction --prefer-dist
php artisan migrate --force
php artisan db:seed --force

# Локальная path repository указывает на изменённый пакет;
# options.versions назначает 1.1.0 только расширению.
php composer.phar require norea/bagisto-announce:1.1.0 --no-interaction
php artisan migrate --force
```

Результат: штатные миграции/сидеры завершены; миграции расширения завершены. Product attribute исправляется идемпотентно; его группа назначается через repository/relationship. В штатном relationship Bagisto `exists()` с сортировкой по pivot alias оказался невалидным SQL; запрос пакета использует `reorder()`.

```bash
# Временная копия root manifest/lock без .git и без version:
# extension требует bagisto/bagisto >=2.5.1 <2.5.2
php composer.phar update norea/bagisto-announce --dry-run --no-interaction
```

Результат первой проверки — отказ:

```text
bagisto/bagisto 1.0.0+no-version-set is the root package and cannot be modified
```

При текущем манифесте без прямого require корневого пакета та же команда разрешает установку: `Lock file operations: 1 install, 0 updates, 0 removals`. Ни `COMPOSER_ROOT_VERSION`, ни `config.platform` для обхода, ни root `version` не устанавливались. Проверка не имитирует PHP/Laravel: использован настоящий PHP 8.4 и lock Bagisto 2.5.1.

```bash
# Отдельный upgrade host; в первом процессе — реальные classes v1.0.0
git archive v1.0.0 | tar -x -C /private/tmp/announce-v100
php /private/tmp/announce-tools/upgrade-v100.php

# Следующий процесс использует новые классы
php artisan migrate --force
BAGISTO_ROOT=/private/tmp/bagisto-announce-upgrade-251 \
  php tests/Integration/verify-upgrade.php /private/tmp/announce-tools/legacy-snapshot.json
php artisan migrate:rollback --step=1 --force
php artisan migrate --force
```

Результат: сохранены attribute ID, все сохранённые значения товара, имя/email/язык/дата предыдущей отправки; legacy consent остаётся null. Повторное сравнение после rollback/remigrate — PASS. Повторяемый аналог создания legacy-данных приложен как `tests/Integration/legacy-fixture.php`: он принимает `BAGISTO_ROOT`, `ANNOUNCE_V100` и путь snapshot; исходный host должен быть уже seeded и без установленной схемы новой версии.

```bash
BAGISTO_ROOT=/private/tmp/bagisto-announce-upgrade-251 \
  php tests/Integration/orphan-preflight.php
```

Результат — PASS: синтетическая orphan-запись вызвала отказ до добавления новых колонок; запись осталась на месте. После проверки удалена только эта тестовая запись и схема восстановлена.

```bash
BAGISTO_ROOT=/private/tmp/bagisto-announce-review-251 DB_DATABASE=announce_feature \
  /private/tmp/announce-tools/php \
  /private/tmp/bagisto-announce-review-251/vendor/bin/pest \
  --configuration=phpunit.xml --colors=never

/private/tmp/announce-tools/php \
  /private/tmp/bagisto-announce-review-251/vendor/bin/pint \
  --config=/private/tmp/bagisto-announce-review-251/pint.json --test

php composer.phar validate --strict
git diff --check
```

**Финальный результат: 24 теста, 1969 assertions, PASS (2.05 s). Pint — PASS, PHP 8.4 syntax lint — 78 файлов, 0 ошибок; Composer validate — valid; `git diff --check` — без ошибок.** Выводы приложены в `pest.log`, `pint-check.log`, `php-lint.log`, `composer-validate.log` и `diff-check.log`. Проверки не используют рабочую БД; Pest оборачивает данные в транзакции. `Mail::fake()` отдельно показывает, что имитация письма без ответа транспорта не выставляет Sent. Успешная отправка проверяется настоящим array transport и отдельно SMTP.

```bash
# Два процесса действительно стартовали параллельно на одном товаре
BAGISTO_ROOT=/private/tmp/bagisto-announce-review-251 \
  php tests/Integration/start-campaign.php 67

# Реальный worker
php artisan queue:work --stop-when-empty --tries=3 --timeout=120

# Повтор реально отправленной кампании
BAGISTO_ROOT=/private/tmp/bagisto-announce-review-251 \
  php tests/Integration/run-campaign.php 25
```

Результат: один процесс вернул `created, campaign_id=25`, второй `rejected` (exit 3). До кампании Mailpit содержал 3 письма: confirmation и 2 штатных уведомления о тестовом заказе. После кампании — 4 письма; после повторного задания — те же 4. Ровно одно письмо с темой `Synthetic concurrent release` адресовано `browser@example.test`. Новый вызов завершённой кампании не отправляет повторно. В интеграционном сценарии SQL-транзакции и очередь настоящие.

Дополнительно создана синтетическая кампания №26 с получателем `worker-retry@example.test` и сохранённой локалью `pl`. Первый worker запускался с `MAIL_PORT=11026` (закрытый локальный порт): транспорт вернул ошибку, состояние осталось `queued`, `sent_count=0`, `notified_at=null`. Затем worker с правильным SMTP дождался штатного 30-секундного backoff и успешно обработал то же задание: `done`, `sent_count=1`, дата отправки заполнена, прежняя локаль `en` восстановлена. В Mailpit появился ровно один `Synthetic SMTP retry`; HTML содержит польскую отписку и одну signed unsubscribe-ссылку. Итоговый счётчик Mailpit — 5. Выводы: `worker-smtp-failure.log`, `worker-smtp-retry.log`, `real-retry-state-before.log`, `real-retry-state-after.log`, `mailpit-summary.json`.

```bash
MAIL_PORT=11026 php artisan queue:work --once --tries=3 --timeout=120
php artisan queue:work --max-jobs=1 --max-time=45 --sleep=1 --tries=3 --timeout=120
```

## Проверка полного удаления

Создан четвёртый одноразовый host `/private/tmp/bagisto-announce-uninstall-251` с собственным скопированным vendor и отдельной БД `announce_uninstall`. До удаления выполнен полный SQL-экспорт в `/private/tmp/announce-tools/uninstall-backup.sql`. Код фактической проверки приложен как [uninstall-check.php.txt](review-evidence/uninstall-check.php.txt).

```bash
# Только внутри отдельной копии, с её .env / DB_DATABASE=announce_uninstall
BAGISTO_ROOT=/private/tmp/bagisto-announce-uninstall-251 \
  php /private/tmp/announce-tools/uninstall-check.php
php composer.phar remove norea/bagisto-announce --no-interaction
php artisan about --only=environment
```

Проверка включает maintenance mode, откат пяти миграций пакета по `--path` и `--realpath`, подтверждение сохранности атрибута/значений после отката, затем явный `AttributeRepository::delete()` после экспорта. После удаления сравниваются содержимое таблицы products и все значения status. **PASS: таблицы пакета удалены; атрибут и его значения удалены только явной операцией; товары и статусы не изменились.** Затем `composer remove` удалил пакет, autodiscovery завершился успешно; Bagisto загрузился без пакета и с `Maintenance Mode OFF`. Выводы приложены в `uninstall-schema.log`, `uninstall-composer.log`, `uninstall-bootstrap.log`. Основные стенды и репозиторий не удалялись.

## Проверка браузером

В in-app браузере на штатной default theme проверены:

1. `/announce-coming`: название, Notify Me и поле email; цены, Add to Cart и Buy Now отсутствуют. Отправка `browser@example.test` показывает просьбу подтвердить почту. Вложенная форма использует `.prevent.stop`, чтобы VeeValidate родительской формы не выполнял обычную GET-отправку.
2. `/search?query=Demo`: обычный товар показывает `$25.00`, Coming Soon — ссылку Notify Me и без цены.
3. `/announce-ordinary`: `$25.00`, Add to Cart; после клика — `Item Added Successfully`, товар в корзине.
4. Реальный проход guest checkout с синтетическим адресом, бесплатной доставкой и Cash On Delivery: страница `/checkout/onepage/success`, **тестовый заказ №1**. Внешний платёж не выполнялся.
5. Ссылка confirmation из настоящего письма Mailpit открыла `Subscription confirmed.`; signed unsubscribe — `You have unsubscribed.`.
6. `/admin/marketing/announcements`: кампания `Completed (1/1)`, стандартная форма; Subscriber DataGrid показывает строку и форматированные даты. Редактор снимает Sent и сохраняет пустую дату, затем устанавливает обратно. Отображается одно штатное flash-сообщение.

Buy Now первоначально выключен настройкой стандартного demo host. Дополнительно feature-тест явно включает настройку и проверяет наличие кнопки у обычного товара и отсутствие у Coming Soon в компоненте `v-product-template`.

## Что осталось / 😧

- **Решение Bagisto по Composer (пункты 12/25).** Прямое ограничение root package неработоспособно при обычной установке без Git. Реализованный runtime guard + metadata не скрывает эту проблему, но пока не одобрен Marketplace. Это препятствует заявлению «полностью готово к публикации».
- Проверенный диапазон намеренно ограничен **2.5.1**. Иные версии, custom themes, альтернативные API-клиенты и сочетания с другими расширениями не проверялись. Поставляемые два view overrides и Cart/Menu adapters нужно сравнивать с upstream при расширении диапазона.
- В браузере полностью оформлен simple product. Серверные тесты дополнительно проверяют объявленный parent/variant и grouped-child обход. Полные пользовательские сценарии configurable/bundle/booking/downloadable товаров в браузере не выполнялись.
- Полное удаление пакета проверено после SQL-экспорта на отдельной копии. Удаление чужих опубликованных overrides и интеграций с другими расширениями не проверялось: в чистом стенде их нет. Переводы проверены программно; редактура носителями всех языков остаётся отдельной задачей.
- SMTP-приём проверен на Mailpit. Реальная доставляемость во входящие не проверялась и статусом Sent не обещается. При аварии между внешним SMTP acceptance и коммитом БД остаётся стандартное для SMTP окно неопределённости; exactly-once не заявляется.
- Полный multi-worker load test на большом числе адресов, аварийное завершение ОС/процесса между SMTP/commit и длительная эксплуатация очереди не выполнялись. Одновременный запуск кампании двумя процессами и обычные повторы/исключения проверены.
- Новый тег, публикация, push и ответ в тикете остаются последующими действиями владельца. Подготовлен только [локальный черновик ответа](marketplace-reply-draft.md).

Источники API: [Composer Bagisto v2.5.1](https://github.com/bagisto/bagisto/blob/v2.5.1/composer.json), [product view](https://github.com/bagisto/bagisto/blob/v2.5.1/packages/Webkul/Shop/src/Resources/views/products/view.blade.php), [Cart](https://github.com/bagisto/bagisto/blob/v2.5.1/packages/Webkul/Checkout/src/Cart.php). Исходники прочитаны также из скачанного тега; используются PHP 8.4 / Laravel 13 именно этого тега.
