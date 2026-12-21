# Automated tests for Bagisto Announce

## Run the release checks

From a Git checkout with the `v1.0.0` and `v1.1.0` tags available, start Docker and run:

```bash
bash tests/Release/run.sh
```

The runner uses PHP 8.4, the Bagisto 2.5.1 source archive (without Git metadata), and a disposable MariaDB 11.4 database. It publishes no ports and does not read a live store configuration or use an external mail service. It requires network access to fetch the public base images, Bagisto archive and Composer packages. The [GitHub Actions workflow](../.github/workflows/release-checks.yml) invokes the same command.

## What the tests check

| Layer | Scenarios | Implementation |
| --- | --- | --- |
| Feature: products and access | Coming Soon defaults off after creating and resaving an ordinary product; existing flags survive migration rollback; purchase is blocked for flagged products, variants and composite selections; guest, authorized and restricted roles follow the expected ACL; ordinary products retain Buy Now. | [ProductsAndRolesTest](../tests/Feature/ProductsAndRolesTest.php) |
| Feature: themes | Both custom theme views take precedence over package overrides; the purchase guard remains in effect; the default theme resolves back to the package override. | [StorefrontViewsTest](../tests/Feature/StorefrontViewsTest.php) |
| Feature: subscriptions | Address validation, normalized deduplication, locale selection, throttling, current signed tokens and idempotent unsubscribe. | [SubscriptionsTest](../tests/Feature/SubscriptionsTest.php) |
| Feature: campaigns | Recipient eligibility, single active campaign, consent checked again before send, transport-aware Sent, locale restoration, partial failure, ordinary duplicate jobs, terminal failure and dependent record cleanup. | [CampaignsTest](../tests/Feature/CampaignsTest.php) |
| Feature: translations | Key and placeholder consistency across all 23 supported locales. | [LocalesTest](../tests/Feature/LocalesTest.php) |
| Clean install and removal | Composer resolves the extension without a root Bagisto version from Git and leaves the host dependency lock entries unchanged. Migrations, routes and config load on a clean host. Rollback removes extension tables without changing products or statuses; attribute removal is explicit. Bagisto still boots after Composer removal. | [Release runner](../tests/Release/in-container.sh) · [Install and removal assertions](../tests/Release/verify.php) |
| Upgrade from 1.0.0 | Legacy attribute ID, product values, subscriber identity, locale and sent dates survive upgrade, rollback and reapply. Historical consent is never inferred. An unfinished campaign or orphan blocks migration without silently changing that data. | [Legacy fixture](../tests/Integration/legacy-fixture.php) · [Upgrade assertions](../tests/Integration/verify-upgrade.php) · [Orphan case](../tests/Integration/orphan-preflight.php) |
| Upgrade from 1.1.0 | A fixture from the published release preserves a Coming Soon value, subscriber state, campaign history and accepted delivery across the candidate update. | [Prior release verifier](../tests/Release/verify-prior-upgrade.php) |
| Worker and SMTP | A real Laravel queue worker gets a connection refusal, leaves Sent unset and schedules a delayed retry. The test makes the job due, verifies one message accepted by a loopback SMTP receiver, then replays the job and verifies no second message. | [Worker fixture](../tests/Release/worker-fixture.php) · [Local receiver](../tests/Release/smtp-sink.php) |
| Build and gate | Strict Composer validation, installed PHP platform requirements, Pint and PHP syntax lint. A known failing assertion must produce a nonzero exit so a printed Laravel exception cannot accidentally pass the gate. | [Release runner](../tests/Release/in-container.sh) |

## Results and limits

See the [second-review acceptance matrix](marketplace-second-review.md) for additional candidate acceptance criteria. The results below are historical for v1.1.0, not for the follow-up release.

The [local release run](review-evidence/release-lifecycle-2026-12-18.md) passed **25 Pest tests with 1,978 assertions**, plus the lifecycle and real worker checks above. Pint and lint covered 84 PHP files. The [v1.1.0 GitHub Actions run](https://github.com/zilber-llm/Bagista-announce/actions/runs/50286614589) also passed the release gate.

The [separate Chromium retest](review-evidence/marketplace-follow-up-2026-12-18.md) covered the Notify me form, the search-card link and adding an ordinary product to the cart. It is not part of the one-command release runner. Custom-theme precedence was tested with a fixture, not with every theme or extension combination. Translation tests check consistency, not linguistic quality. SMTP acceptance is not inbox delivery; the retry test does not claim exactly-once behavior across a crash between SMTP acceptance and recording Sent.
