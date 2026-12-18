# Marketplace checklist · ticket #715665

The numbers below follow Team Bagisto’s review of 17 December 2026, not the internal work-report numbering. The [work report](marketplace-review.md) and [evidence index](review-evidence/README.md) describe the checks run for the development bundle. Those earlier results are historical; see the [18 December retest](review-evidence/marketplace-follow-up-2026-12-18.md) for checks after the clarification.

| # | Reviewer request | Implementation / verification |
|---|---|---|
| 1 | Coming Soon defaults to off; saving must not enable it. | Attribute migration and stock admin form tests, including re-saving an ordinary product. |
| 2 | Label the new switch in every locale. | Localized attribute and locale parity tests. |
| 3 | Make the attribute user-defined and document removal. | User-defined attribute, rollback and separately verified uninstall. |
| 4 | Integrate the storefront without manual core edits. | Bagisto approved two overrides via `prependNamespace`. Notify Me uses the render event. README lists both views and explains precedence and conflicts. |
| 5 | Block purchases on the server. | Cart guard and feature checks for ordinary/Coming Soon and child products. |
| 6 | Restrict subscriptions; consent and unsubscribe. | Only enabled Coming Soon products; double opt-in, unsubscribe, validation, deduplication and rate limits. |
| 7 | Document the asynchronous worker. | README instructions and real database worker with a test SMTP receiver. |
| 8 | Support limited admin roles via ACL. | Configured ACL; negative and positive checks for direct routes and custom roles. |
| 9 | Mark Sent after successful sending. | Mark after transport acceptance; failed SMTP does not mark Sent. Inbox delivery is not claimed. |
| 10 | Prevent simultaneous campaigns for a product. | Transactional product lock, unique active campaign, retry tests and two-process evidence. |
| 11 | Use the subscriber’s locale and restore it. | Storefront locale capture and worker checks on success and exception. |
| 12 | Correct version requirements. | PHP 8.4 / Laravel 13 in manifest and README; Bagisto 2.5.1 metadata and runtime check. The Marketplace accepted this approach under #25. |
| 13 | Register menu and ACL via config and mergeConfigFrom. | Both config files are registered by the provider; menu and roles verified. |
| 14 | Contracts, proxies, repositories, Concord and fillable. | Package registration plus real repository feature tests. |
| 15 | Use repositories rather than DB facade in controllers/jobs/views. | Repository/service access, Subscriber model in use, legacy name retained during upgrade. |
| 16 | Create the attribute via AttributeRepository. | Clean migration and data-preserving upgrade. |
| 17 | Cascading product foreign keys. | Cascade and orphan preflight checks. |
| 18 | Use Bagisto base controllers and Form Requests. | Admin/shop controllers and separate validation; HTTP feature tests. |
| 19 | Before/after application events. | Subscription and campaign events documented; third-party listener integration not tested. |
| 20 | Follow Bagisto route naming. | Named shop/admin routes and route-list verification. |
| 21 | Kebab-case translations and all 23 locales. | Key and placeholder parity; native-language copy review not claimed. |
| 22 | Use standard Admin UI conventions. | DataGrid, standard form/flash/date helpers; admin browser checks. |
| 23 | Use a Vue storefront form with Axios and pushOnce. | Default theme browser form and confirmation flow. |
| 24 | Pint, appropriate docblocks, no in-method comments. | Current Pint and PHP lint pass in the release gate. |
| 25 | Bagisto Composer constraint and repository spelling. | Bagisto withdrew the root-package constraint and accepted PHP/Laravel + metadata + runtime check. No repository rename before owner approval; Composer package name stays unchanged. |

**D — Automated checks:** 25 Pest tests, 1,978 assertions. The [release gate](review-evidence/release-lifecycle-2026-12-18.md) also verifies clean install, uninstall, preservation on upgrade from 1.0.0, rollback/reapply, both migration preflights, and SMTP failure/retry with no duplicate delivery. The earlier [browser run](review-evidence/marketplace-follow-up-2026-12-18.md) checks the standard storefront.

**Before publication:** review the prepared candidate, confirm the repository spelling decision, and get owner approval to publish the final tag and send the ticket reply. Marketplace acceptance remains pending until the reviewer retests the tagged version.
