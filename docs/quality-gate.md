# Bagisto Announce: cumulative Quality Gate

**Release decision:** fail closed. A skipped, unexecuted or infrastructure-failed check is not a pass. Evidence must name the exact commit, exported archive hash, Bagisto version, PHP version, database engine and browser version. Do not equate test count with complete coverage. Preserve individual regression tests; an issue adds an invariant, generated inputs or an integration contract. New routes, config field types and locale namespaces are auto-discovered or must declare their interaction/fixture strategy. No tests against the merchant's production store.

## Required gates

| Gate | General acceptance contract | Executable evidence |
|---|---|---|
| G01 Installation & ownership | Install on a clean supported host without Git metadata; preserve native product values and core files; uninstall/reinstall without losing unrelated data; every supported upgrade path preserves persisted state. Unsupported hosts must remain operable. | Release lifecycle, verification/upgrade scripts, unsupported host test; repeat when changing compatibility range. |
| G02 Business eligibility | For any explicit/inherited flag × enabled × visible × channel tuple, subscription, card status, listing, counts and purchase protection agree with the policy, including variants. UI hiding is not authorization. Ordinary checkout stays usable; stale cart lines removed without losing healthy items. | Generated ProductInvariantTest plus native cart, announcement availability, product/role, storefront regressions. |
| G03 Consent & privacy | Only permitted addresses/products accept opt-in; normalize duplicate identities, bounded rate, explicit opt-in; tokens single-use, stale invalid, unsubscribe repeat-safe. State transitions and interleaving requests cannot reactivate without consent. | SubscriptionStateInvariantTest generated traces; SubscriptionsTest, AnnouncementAvailabilityTest, AnnouncementSettingsTest. |
| G04 Delivery integrity | Set sent only after transport acceptance; every eligible recipient exactly once per campaign under routine retries, duplicates, reordered/partial queue dispatch, listener failures; never pool unrelated recipients; terminal failure releases lock after pending work resolves. | CampaignBatchInvariantTest derives edge populations from batch size, checks nonoverlap and replay in reverse order; CampaignFaultInvariantTest injects real queue writes and transport failures at different boundaries; CampaignsTest, CampaignReviewTest; real SMTP lifecycle. |
| G05 Scalability | Finite collections and bounded independent batches; JSON lists regardless of sparse IDs; pagination and query-growth budget; failure/timeout fallback does not harm ordinary products. | AnnouncementAvailabilityTest, CampaignReviewTest, CampaignBatchInvariantTest, card-status.cjs; portable normalized SQL assertions. |
| G06 Host integration & ACL | Native events, routes, menu, ACL, config, translations, repository/Concord contracts; no core class replacement. Discover all admin routes and ensure every one has ACL, guests/restricted roles denied. Native navigation shows authorized index routes; fallback does not substitute for main menu. | IntegrationContractTest, CartMenuReviewTest, ProductsAndRolesTest, NativeCartIntegrationTest, MarketplaceConventionsTest, static.php; actual role-editor browser scenario verifies ancestor propagation and native menu against a synthetic role. |
| G07 Native configuration E2E | Every discovered merchant setting has an interaction strategy; use real browser, native save, reload persisted values; legal limits accepted, max+1 rejected with visible feedback and unchanged DB; server-side validation includes Unicode lengths, booleans, arrays and numeric values independent of browser rules. | fixture.php, browser.cjs, AnnouncementSettingsTest; ConfigurationInvariantTest generates server length checks. |
| G08 UI contracts | Native detail column, one form, no nested forms or controls conflict, all allowed copy can fit; email usable and button accessible at 320/375/768/1024/1440, ordinary product unchanged. | Browser-generated label variants and viewport matrix, StorefrontViewsTest. Actual 23-locale storefront sessions × four widths also verify page language, direction, translated label, input usability and overflow. |
| G09 Localization | All package locale files and keys (not just app.php), locale inventory equals supported host set, placeholders intact, meaningful translations; human semantic review for new/changed strings. | static.php inventory across 23 locales and all namespaces, LocalesTest, explicit Hindi regression; lexical heuristic is not semantic proof. |
| G10 Distribution | Version metadata/README/changelog agree, internal material excluded, relative links resolve **inside actual archive**. Test installing exported merchant tree, without copying test harness into it. | check-dist.sh, distribution.py, tests/Release/run.sh lifecycle; after publish re-download package and compare hash/content. |
| G11 Code conventions | Repository boundaries, provider/menu/ACL integration, Contracts/Proxies, request classes, kebab-case translation keys, route identifiers with underscores, Pint/php lint; manual review for meaningful docblocks and comments. | MarketplaceConventionsTest, static.php, Pint, source review checklist. |
| G12 Negative control | The gate must reject the known-bad 1.1.2 baseline; deliberate mutations of one critical invariant (guard/eligibility, send-before-commit, locale completeness, UI saves) must cause nonzero exit; never weaken assertions to make a run green. | mutations.sh makes deterministic, reversible negative controls for purchase guard and campaign accounting in the installed disposable tree; record static/browser baseline and further targeted mutation evidence before tag. |

## Full review-to-invariant traceability

IDs refer to Webkul ticket #715665. The cumulative list includes every requested issue and recommendation. Existing tests remain mandatory. A description below stating an intended contract is not evidence that an unexecuted check passed.

| Review | Generalized invariant / acceptance |
|---|---|
| R1.01 default Coming Soon | G01/G02 defaults off, repeated unchanged admin saves and upgrade preserve old decisions. |
| R1.02 missing label | G09 all registered fields have labels for all locales, render not raw keys. |
| R1.03 uninstall attribute | G01 user-defined removable attribute, conservative uninstall and explicit cleanup preserve core data. |
| R1.04 core view edits | G06/G08 no overwritten merchant files, only necessary namespace overrides and native events; custom themes stay usable. |
| R1.05 announced purchase | G02 all server entry points deny explicit/inherited announced line, ordinary checkout unaffected. |
| R1.06 any product/email | G02/G03 validate actual product policy, consent/confirmation, unsubscribe in all release email. |
| R1.07 sync queue timeout | G04/G05 worker prerequisite documented, bounded queued jobs. |
| R1.08 restricted roles | G06 enumerate protected routes; native ACL and authorized navigation. |
| R1.09 false Sent | G04 prove transport acceptance, failure and retry; status not merely queued. |
| R1.10 simultaneous campaigns | G04 lock per product; released only when lifecycle permits. |
| R1.11 locale preference | G03/G04/G09 subscribe in shopper locale, recipient-specific messages, restore locale on success/failure. |
| R1.12 version requirements | G01/G10 supported PHP/Laravel/Bagisto requirements consistent with host. |
| R1.13 config menu ACL | G06 native merge configuration and no global Menu substitution. |
| R1.14 Concord architecture | G06/G11 contract/proxy/repository/registration for each model, fillable not open guarded defaults. |
| R1.15 repository data access | G11 no DB facade/model query construction in controllers/jobs/views; semantic review for boundaries. |
| R1.16 attribute repository | G01/G11 creation through native repository. |
| R1.17 FK cascades | G01/G04 scoped cascading removal, unrelated state preserved. |
| R1.18 controllers/requests | G06/G11 native base controllers and Form Requests. |
| R1.19 integration events | G04/G06 explicit before/after, failing listeners never undo accepted transport. |
| R1.20 routes | G06/G11 named route convention, no hyphens in symbolic name; URL can stay stable. |
| R1.21 all locales and kebab keys | G09 all supported namespaces × locale × keys/placeholders; real translation. |
| R1.22 UI guidelines | G08/G11 one flash, native DataGrid and form/date formatting, no unnecessary inline style. |
| R1.23 Vue Notify | G08/G06 native Vue/Axios script registration; browser submission not just API. |
| R1.24 code quality | G11 Pint, lint, docblocks and comment review. |
| R1.25 Composer/naming | G01/G10 valid constraints; clarification: root Bagisto **must not** be Composer-required; runtime compatibility, README and metadata. |
| R1.D tests | G01–G11 preserve regressions for migrations, product save, opt-in, ACL, queue/mail, sent status and cart. |
| R1 clarification override | G06/G08 namespace prepend; only product/card override, other lines track upstream, event-based insertion, server guard and README conflict note. |
| R2.A1 stale cart | G02 every state transition before each cart/checkout revalidation; mixed cart unaffected. |
| R2.A2 unavailable products | G02 generated 32-state matrix. |
| R2.A3 duplicate listener failures | G04 accepted mail committed before integration listeners. |
| R2.A4 queue submit failure | G04 failure at any submission boundary unlocks safely. |
| R2.A5 child products | G02 consistent exact-product policy across admin/collections/campaigns. |
| R2.A6 menu active | G06 current route determines native active state, leaf-only fallback conditional. |
| R2.A7 resubscribe | G03 model of request, confirm, unsubscribe, re-request and replay. |
| R2.B8 campaign scaling | G04/G05 exact partition at 1, B-1, B, B+1, 2B+1; independent retries. |
| R2.B9 listing scaling | G05 pagination, no N+1, bounded status lookup with failures. |
| R2.C10 repository | G11 scan all affected areas, review query ownership. |
| R2.C11 conventions (six) | G09/G10/G11 docblocks, comments, multiline format, Pest scoped DB assertions, current manifest, Hindi term. |
| R2 recommendation placement | G08 form in details and exactly once; custom theme fallback. |
| R2.D automated coverage | G02–G06 additive tests, prior suite retained. |
| R3.1 unsupported host | G01 native store, admin, CLI stay usable; warn admin only. |
| R3.2 placement/responsive | G08 real viewport matrix, general content boundaries. |
| R3.3 admin config | G07 enumerate and save all settings, locale/channel scope, disabled opt-in and consent. |
| R3.4 card object/fallback | G05 status is always array, bounded request, transport failures fail open presentation but not purchase authorization. |
| R3.5 global core bindings | G06 no replacing Cart/Menu, competing binding test. |
| R3.6 alias/archive | G10 metadata and archive contents, no stale branch alias. |
| R4.1 validator failure | G07 native browser Save + reload; enumerate **all** config fields, no unsupported client rules, server bounds. |
| R4.2 native menu | G06 menu restored by configuration; test child-only and parent+child via actual Roles UI, no fallback for native path. |
| R4.3 locale coverage | G09 all translation namespaces discovered, all 22 non-English locales; semantic review. |
| R4.4 long label | G08 all valid lengths, words/Unicode and viewport/container combinations, minimum input width and tap target. |
| R4.5 docs/routes | G10 every exported Markdown link, current version; G11 route names from source. |
| R4 recommendations | G07 browser configuration; G05 portable SQL assertion; G11 continued repository/test convention review. |

## 2.0 extension obligations (not implemented in 1.1.x)

Retain every gate, add payment and fulfilment state machine, gateway sandbox per supported gateway, duplicate/out-of-order callbacks, cancel/refund/dispute and pending recovery, exact paid amount/currency, no download before readiness + verified payment, owner-only access, stock/shipping separation with native orders. Test transitions for digital and physical independently; actual source archive, upgrade path, supported gateways, cancellation/refund and access controls must accompany Marketplace submission.

## Running and reporting

CI has independent distribution and lifecycle jobs. Lifecycle builds an isolated test image, installs the exported tree, runs PHP and JS checks, worker/lifecycle and the real browser on loopback. Local use from a clean committed candidate:
```sh
bash tests/QualityGate/run.sh
```
A nonzero stage or missing evidence blocks release. This document maps scope; **manual convention/semantic reviews and any uncovered strategies must be explicitly signed off**, not counted as automatic passes. Before merging, finish verifying the new gate on the known-bad baseline and corrected candidate, and record exact output.

The full release command also requires `QUALITY_ATTESTATION`, an external JSON file bound to the exact commit and archive SHA-256. Run `python3 tests/QualityGate/attest.py` to see the required reviews and identity. Each review entry must contain `result: passed`, `reviewer`, and `evidence`. Do not fabricate manual approval. Automated CI can be green without a release attestation; a release decision cannot.

## Historical counterexample gate

Run the current business contract tests against actual installed archived versions. `ANNOUNCE_HISTORICAL=1` prohibits source fallback: missing newer implementation methods are not evidence of old bugs. Use historical JUnit assertion messages and require the specific counterexamples in `history-summary.php`; a bootstrap, syntax, connection failure, skipped test or missed counterexample invalidates the historical result. Run stock form geometry in real Chromium and host availability at the version boundary. R4 checks are validated against the original v1.1.2 with original config, ACL, settings translations and export content. A current passing suite alone is not sufficient.
