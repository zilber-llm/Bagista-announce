# Bagisto Announce

Coming-soon products, confirmed email subscriptions and queued release announcements for Bagisto. Composer package: **`norea/bagisto-announce`** (MIT).

This README covers **1.1.3**.

- [Store owner guide](docs/store-owner-guide.md): installation, daily workflow and upgrades.
- [Release notes](docs/releases/1.1.3.md): changes and compatibility.
- [Quality Gate](https://github.com/zilber-llm/Bagista-announce/blob/v1.1.3/docs/quality-gate.md): mandatory release checks, invariant traceability and reproduction.
- [Marketplace checklist](https://github.com/zilber-llm/Bagista-announce/blob/v1.1.2/docs/marketplace-checklist.md) and [second-review acceptance matrix](https://github.com/zilber-llm/Bagista-announce/blob/v1.1.2/docs/marketplace-second-review.md): review traceability.

## Compatibility

- PHP **8.4+** (`^8.4`), Laravel **13** (`^13.0`). Tested with PHP 8.4.29 and Laravel 13.39.0.
- Supported Bagisto range: **`>=2.5.1 <2.5.2`**. Only **2.5.1** has been tested. The same range is recorded in `composer.json` under `extra.bagisto`; Announce does not activate on other host versions; storefront, admin and Artisan keep running. An admin notice and application warning identify the mismatch. If upgrading beyond this supported range, hide existing Coming Soon items before upgrading until a matching Announce release is installed; the fallback add guard cannot guarantee enforcement on an unverified core.
- Automatic storefront integration supports Bagisto 2.5.1's **standard default theme**. Custom themes require an integration review.
- A transactional MySQL/MariaDB database and a persistent asynchronous queue. Use the same database connection for Bagisto products and the announcement tables.

### Why there is no Composer `require` on `bagisto/bagisto`

A normal Bagisto installation without Git metadata can have Composer root version `1.0.0+no-version-set`. A dependency on `bagisto/bagisto >=2.5.1 <2.5.2` then fails because Composer cannot replace the root package. This was reproduced using the actual 2.5.1 root manifest, without `COMPOSER_ROOT_VERSION` or an edited root version. See [Composer's explanation](https://getcomposer.org/dep-on-root).

The manifest requires only PHP and Laravel, records the Bagisto range as metadata, and checks the actual host version at runtime. Bagisto 2.5.1 itself provides Concord. The Marketplace team accepted this compatibility approach in ticket #715665. Do not use a fictitious `provide`, `replace`, a wildcard host dependency or a forced root version to hide the failure.

## Installation

Install and seed Bagisto **before** installing Announce. The extension adds a product attribute using the seeded Bagisto attribute family.

Once tag `v1.1.3` is available on Packagist, use:

```bash
composer require norea/bagisto-announce:^1.1
php artisan migrate
php artisan optimize:clear
php artisan responsecache:clear
```

To test an untagged checkout in a disposable Bagisto installation, register it as a path repository and assign the local extension version explicitly:

```bash
composer config --json repositories.announce-path '{"type":"path","url":"/absolute/path/to/Bagista-announce","options":{"symlink":true,"versions":{"norea/bagisto-announce":"1.1.3"}}}'
composer require norea/bagisto-announce:1.1.3
```

Then run the same migration and cache-clear commands. The local version applies only to the extension, not to the Bagisto root package.

No core edits, theme edits, manual Blade includes or CSRF exemptions are required. The package prepends its storefront view namespace and overrides exactly two Bagisto 2.5.1 views:

- `shop::products.view` (`products/view.blade.php`).
- `shop::components.products.card` (`components/products/card.blade.php`).

Coming-soon pages omit prices, quantities, Add to Cart and Buy Now; catalog cards link to Notify Me. Price-offer structured data is omitted on coming-soon detail pages. The default product template places the Notify Me render event in the product information, outside the cart form. The package still listens to `bagisto.shop.products.view.before` as a fallback for custom themes.

A custom theme's own copies take precedence; if it omits the render event, add it to the theme to show Notify Me. The server-side cart and checkout guard still applies even when a theme renders its own buying controls. Other extensions overriding the same views can conflict; check the rendered storefront and reconcile competing overrides before deployment.

The source templates and standard translated labels derive from Bagisto 2.5.1 (MIT); see [the retained upstream license](docs/BAGISTO-LICENSE). They must be reviewed against upstream before widening compatibility.

## Upgrade within 1.1.x

Back up the database, finish existing queue work and follow the [1.1.3 release notes](docs/releases/1.1.3.md#upgrade). Update Composer dependencies, run migrations, clear caches and restart the workers.

## Upgrade from 1.0.0

1. Back up the database, published configuration and customized views. Put the shop into maintenance mode (`php artisan down`). Stop new campaign launches, let old workers finish, then stop them before replacing code. Resolve old `queued`/`sending` campaigns explicitly; the migration refuses unfinished legacy campaigns.
2. Replace the extension, then run `php artisan migrate`. The separate repair migration updates the attribute through `AttributeRepository`, preserves its ID, all saved product values and product statuses, sets default `0` and `is_user_defined=1`, and supplies translated labels. The attribute remains in the same family groups as `featured`.
3. The schema migration checks orphaned product references **before** making its schema changes. It stops with a row count if any exist; export and resolve them explicitly, then retry. It never silently deletes orphaned records. Foreign keys then cascade product deletion to subscribers/campaigns and their delivery records.
4. Existing `email`, `name`, `locale` and `notified_at` are preserved. The legacy `name` column is retained for data compatibility; new forms do not collect names. Existing subscriptions remain **unconfirmed**. Historical sent dates are not treated as consent. An interested customer can request a new confirmation through the product form.
5. Clear compiled views, configuration and response caches; restart workers and bring the shop back up (`php artisan up`). Old published views must be reviewed for the new form/route names. New translations/configuration use kebab-case keys; the old `attribute_code` configuration alias is accepted to preserve customized attribute codes. Replace it with `attribute-code` in your published config.

## Queue and mail

For example, configure:

```dotenv
QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=180
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_FROM_ADDRESS=announce@example.test
MAIL_FROM_NAME="Test Store"
```

Create queue tables if your Bagisto installation does not already have them, migrate, and supervise a worker:

```bash
php artisan queue:work database --tries=3 --timeout=120
php artisan queue:restart
```

Use a persistent queue, never `sync` for production sending. The queue's `retry_after` must exceed the worker timeout. Configure an SMTP timeout below the worker timeout. The worker must share the application's URL, key, database and mail configuration. All testing should use a local SMTP receiver such as Mailpit and synthetic addresses.

A confirmation job contains a signed link expiring after 48 hours. Duplicate requests do not create duplicate subscribers or repeatedly mail confirmations; another confirmation may be requested after 24 hours. An unsubscribed reader may immediately start a fresh opt-in within the same request limits. Limits are 10 requests/minute/IP and 3/hour/normalized email. Storefront `web`/`shop` middleware supplies sessions, CSRF and the current channel's locale; a client-supplied language is not trusted independently of that middleware.

Only confirmed, not-unsubscribed, not-notified subscriptions are eligible for a release campaign. Each message contains a signed unsubscribe link. The worker uses each subscriber's saved locale and restores its previous locale in `finally`, including transport failures. Admin-authored subject/body are sent verbatim as plain text; the email layout and actions use the recipient's locale. Email is normalized to lowercase and plain-text content is escaped before rendering.

The product row lock and unique nullable `active_product_id` permit **one active campaign per product**. A durable per-campaign/per-subscriber delivery snapshot survives retries. Worker attempts skip successful deliveries and recheck confirmation/unsubscribe immediately before sending. Recipients are queued in bounded batches. If queue submission fails, the campaign is marked failed and releases its product lock. Once submitted, batches retry independently; terminal batch failure releases the lock when no pending batches remain. Then start a new campaign for any remaining eligible subscribers; retrying the old inactive job is a no-op.

**Sent** means the transport accepted the message, not that it reached the inbox. This timestamp is set inside the worker only after synchronous transport acknowledgement; putting a job on the queue does not set it. There is no second queue layer inside the mailable. Null/cancelled transport responses and exceptions leave the recipient pending. Ordinary retries and duplicate job execution skip committed successes. SMTP cannot provide an exactly-once guarantee across a process crash after external acceptance and before the database commit; reconciliation is required in that narrow ambiguity window.

## Administration and extension points

Grant **Marketing → Announcements** (`marketing.announcements`) to a role, then open the native **Marketing → Announcements** menu. Announce registers the menu and ACL using Bagisto configuration without replacing Menu. A shortcut appears only for legacy custom roles that have the child permission but not its Marketing parent; it does not grant other marketing access. Under **Configuration → General → Announce** you can disable new opt-ins, customize the form text, or require separate consent. Disabling new opt-ins does not expose Coming Soon items for sale or disable existing unsubscribe links.

The screen uses standard admin forms, paginated announcement cards and a paginated, searchable Subscriber DataGrid. A visible configurable variant that inherits Coming Soon stores its subscribers and counts under its own product ID; campaigns for the parent and variant have separate audiences. Open a row's edit action to change Sent. A manual change sends no mail, does not confirm consent and cannot override an unsubscribe. Editing sent flags is refused while the product has an active campaign. Dates use `core()->formatDate()`; the layout displays flash messages once.

The package registers Contracts, Proxies and Repositories through a Concord `ModuleServiceProvider`. Models use explicit `$fillable` lists. Controllers, jobs and views do not query the DB facade directly.

Events:

- `announce.subscription.before` / `announce.subscription.after`: subscription request / persisted subscription.
- `announce.campaign.before` / `announce.campaign.after`: campaign creation / completed campaign.
- `announce.campaign.send.before` / `announce.campaign.send.after`: individual transport send.

Before-hooks run within the relevant transaction. The post-send and campaign completion hooks run after commit; their exceptions are reported without reversing the recorded delivery or campaign state. Cart protection uses `checkout.cart.add.before` and checks every prepared composite line before persistence. Cart validation now removes only lines that became unavailable, so shoppers can continue with the remaining items.

Public routes: `shop.announce.card_status`, `shop.announce.notify`, `shop.announce.confirm`, `shop.announce.unsubscribe`. Admin routes start with `admin.marketing.announcements`, with `index`, `send`, `subscribers`, and `subscribers.update` suffixes. The card-status URL remains `/announce/card-status`; its symbolic route name uses an underscore. The main admin URL remains unchanged.

## Rollback and removal

The attribute-create and metadata-repair migrations deliberately retain the attribute and product values on rollback. Reintroducing the inherited `featured` defaults would bring back the bug. Rolling back the security migration removes its new consent/delivery fields and FKs; back up those records before any rollback. Rolling back the initial table migrations deletes announcement tables, so export subscription/campaign data first.

For permanent removal, stop/drain workers, export the tables and attribute values, and decide which products should remain unavailable after the package's purchase guard is removed. Remove any old published partials or overrides. If the attribute must also be deleted, use Bagisto's attribute administration or `AttributeRepository::delete($id)` **only after exporting its values**; that deletion is intentionally not an automatic migration rollback. Finally remove the Composer package and clear caches. No uninstall operation bulk-updates product statuses.

## Tests

Run the release checks from a Git checkout with both the `v1.0.0` and `v1.1.0` tags and Docker available:

```bash
bash tests/QualityGate/run.sh
```

The mandatory release gate runs the automated distribution, isolated stock-host, historical, mutation, SMTP, browser, localization and upgrade checks and verifies an explicit review attestation bound to the exact commit and archive. CI runs both automated jobs and an aggregate `quality-gate` check. See the [Quality Gate procedure](https://github.com/zilber-llm/Bagista-announce/blob/v1.1.3/docs/quality-gate.md). No remote tests are triggered by running it locally. A release must not be tagged while any applicable check or attestation is missing or failing.

Feature tests follow Bagisto's Pest conventions and run against an installed, seeded disposable host. Database names must start with `announce_`; never use a real shop database. Install this package into that host and run its migrations first. `BAGISTO_ROOT` selects the test host; it is unrelated to Composer root-version resolution.

```bash
BAGISTO_ROOT=/path/to/bagisto DB_DATABASE=announce_feature \
  php /path/to/bagisto/vendor/bin/pest --configuration=phpunit.xml
php /path/to/bagisto/vendor/bin/pint --config=/path/to/bagisto/pint.json --test
```

The feature database should start with Bagisto seed data and no announcement subscriptions/campaigns. Integration scripts in `tests/Integration` additionally require `APP_ENV=testing` and an `announce_*` database. `orphan-preflight.php` rolls back and reapplies the last schema migration and creates/deletes a synthetic orphan: use a dedicated upgrade-test database only. See [the historical report](https://github.com/zilber-llm/Bagista-announce/blob/v1.1.2/docs/marketplace-review.md) for actual commands, results, concurrency/worker runs and browser coverage.

## Repository spelling

Keep `norea/bagisto-announce` and the current `zilber-llm/Bagista-announce` repository unchanged for this review. A later owner-approved rename to `Bagisto-announce` should be accompanied by checks of redirects, Composer's source/dist URLs, Packagist webhooks, CI, deploy keys, badges and documentation links. Do not combine a repository rename with a package-identifier rename.
