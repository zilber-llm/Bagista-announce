# Marketplace clarification retest (2026-12-18)

- Clean Bagisto 2.5.1 tag archive, without Git metadata; PHP 8.4.29, Laravel 13.39.0, MariaDB 11.4.
- Core migrations and seed ran before Announce installation, as documented. Composer saw the Bagisto root as `1.0.0+no-version-set`, installed only Announce into the lock, and changed no upstream package or development package entries. Bagisto supplied Concord 1.18.1.
- Announce migrations passed; `composer validate --strict`, platform requirements, PHP lint and Pint passed (80 PHP files).
- The custom-theme fixture exercised precedence for both namespaced views and verified that server-side cart denial remains active. It is not a compatibility guarantee for arbitrary themes.

## Pest

```text
PASS  tests\Feature\CampaignsTest
  ✓ it queues once, excludes unconfirmed and unsubscribed, and prevents… 2.18s
  ✓ it marks sent only after transport success and skips repeated execu… 0.55s
  ✓ it does not mark sent when Mail fake supplies no transport acknowle… 0.39s
  ✓ it restores locale after a mail transport exception and retries wit… 0.45s
  ✓ it rechecks unsubscribe after the recipient snapshot                 0.43s
  ✓ it scopes manual sent changes and refuses edits during a campaign    0.50s
  ✓ it retains a successful recipient when the next transport call fail… 0.44s
  ✓ it releases the active product on terminal failure so remaining rec… 0.41s
  ✓ it cascades subscribers, campaigns and deliveries when a product is… 0.39s

   PASS  tests\Feature\LocalesTest
  ✓ it provides the same kebab-case keys and placeholders in all 23 loc… 0.27s

   PASS  tests\Feature\ProductsAndRolesTest
  ✓ it repairs attribute metadata without changing existing product val… 0.52s
  ✓ it keeps an unchanged ordinary product purchasable and rejects anno… 0.73s
  ✓ it guards announced variants through their parent                    0.51s
  ✓ it redirects an admin guest                                          1.02s
  ✓ it permits a full administrator and the announcements role           0.61s
  ✓ it denies a restricted role through direct read and write routes     0.33s
  ✓ it serves the subscriber datagrid and scoped sent editor to an auth… 0.97s
  ✓ it refuses a coming-soon child selected through an ordinary grouped… 0.52s
  ✓ it keeps Coming Soon off through the standard admin product create…  0.83s
  ✓ it replaces purchase controls on the standard theme while preservin… 2.43s

   PASS  tests\Feature\StorefrontViewsTest
  ✓ it keeps both theme overrides first and still guards purchasing on…  0.57s

   PASS  tests\Feature\SubscriptionsTest
  ✓ it validates email and refuses an ordinary product                   0.51s
  ✓ it deduplicates normalized emails and stores the middleware locale   0.49s
  ✓ it throttles repeated requests                                       0.50s
  ✓ it confirms only signed current tokens and unsubscribes idempotentl… 0.80s

  Tests:    25 passed (1978 assertions)
  Duration: 17.97s
```

## Browser (Chromium, local storefront, synthetic data)

```text
PASS: coming-soon detail rendered, buttons absent, Vue subscription submitted
PASS: ordinary product keeps Buy Now and successfully adds to cart
PASS: search results use the Coming Soon card and link to product
```

## Upstream dependency audit

Composer reported 142 advisory entries across 27 production dependencies of the unmodified Bagisto 2.5.1 lock. Announce added no new dependency versions. This is separate from the extension checks; review advisories and supported upstream updates before deploying to a production store. No upstream dependency upgrades were made during this retest.

The earlier upgrade/removal and actual worker/SMTP runs are documented separately. No tag, release, or public repository update was made.
