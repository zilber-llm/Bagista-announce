# Bagisto Announce: store owner guide

Announce lets shoppers subscribe to a release announcement for a Coming Soon product. It does **not** accept preorders, take payment, publish products, or deliver purchased files.

## Before you install

- Use an installed and seeded **Bagisto 2.5.1** shop with PHP 8.4, Laravel 13, and transactional MySQL or MariaDB.
- Configure a persistent queue, a supervised worker, and the shop's mail transport. The worker must share the shop's app URL, key, database and mail settings; otherwise signed confirmation and unsubscribe links can fail.
- Try installation or upgrade on staging first. The default storefront theme is supported automatically. See [theme compatibility](../README.md#installation) before using a customized storefront.

After `v1.1.3` is available on Packagist, run from the seeded Bagisto installation:

```bash
composer require norea/bagisto-announce:^1.1
php artisan migrate
php artisan optimize:clear
php artisan responsecache:clear
```

For an untagged checkout, use the [local installation procedure](../README.md#installation). For queue setup and timings, see [Queue and mail](../README.md#queue-and-mail).

## Set up a Coming Soon product

1. Open a product in Bagisto admin, enable **Coming soon**, and save. This setting is off by default. Keep the product visible on the storefront if shoppers should find its preview.
2. Open the product as a shopper. On the default theme, the price and buying controls are hidden and **Notify me** is shown. The server blocks purchases while the flag is on even if a custom theme still shows buying controls. If a product in a cart changes to Coming Soon, only the affected line is removed; other items remain available.
3. Request a notification using a test address. Follow the confirmation link in the email. An unconfirmed address does not count as an eligible recipient. The link expires after 48 hours.

## Send the release announcement

1. Grant the relevant staff role **Marketing → Announcements**, then open the **Marketing → Announcements** menu. A shortcut is available only for legacy leaf-only permissions. Within that screen, find the product and open **Subscribers** if you need to inspect the list.
2. While the product is **still marked Coming Soon**, enter the **Subject** and **Content**, then click **Send**. The number beside Send is the count of eligible recipients. A product without recipients or with a campaign already active cannot start another one.
3. The worker sends to confirmed subscribers who have not unsubscribed or already been notified. Each announcement includes an unsubscribe link. The subject and content are sent as entered; the surrounding email text follows the recipient's saved language.
4. To open sales, turn off **Coming soon** and verify stock, price and the purchase controls. This is a separate manual step. Queueing an email does not change the product status, and a mail worker may send before you clear the flag. If you send before the product is purchasable, use wording that gives the actual planned availability.

**Pending** means queued. **Processing** means the worker is handling the campaign. **Sent** means the SMTP transport accepted a message, not that it reached the inbox. Following a terminal failure, fix the mail issue and start a new campaign for remaining eligible recipients if the product is still Coming Soon. If sales are already open, do not toggle Coming Soon merely to retry the campaign: it would block purchases again. A manual adjustment to the **Sent** field changes the record only; it sends no mail and does not establish consent.

## Upgrade or remove the extension

For upgrades within 1.1.x, follow the [current upgrade steps](releases/1.1.3.md#upgrade). The legacy migration notes below apply to 1.0.0.

Back up the database, published configuration and customized views. Stop new campaign launches, let old jobs finish, and stop the old workers before changing versions. The upgrade refuses to proceed if there are unfinished legacy campaigns or records referencing missing products. Resolve the cause and retry; the migration does not silently delete those records.

The upgrade preserves product settings and legacy subscriber details and sent dates. It does **not** infer consent from those dates. Existing subscribers are unconfirmed until they confirm through the current workflow. Review any previously published custom views and restart the workers after applying the upgrade. See the [complete upgrade procedure](../README.md#upgrade-from-100).

Before uninstalling, decide which products must stay unavailable: removing Announce also removes its server-side purchase block. Export announcement data and attribute values, then follow [Rollback and removal](../README.md#rollback-and-removal). An automatic rollback does not delete the Coming Soon attribute or change normal product statuses.
