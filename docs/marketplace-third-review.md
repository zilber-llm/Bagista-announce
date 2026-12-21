# Third Marketplace review: acceptance matrix

This work is confined to the public 1.1.2 maintenance line; the private NOREA
preorder branch is not changed. Before future 2.0 publication, carry the same
six checks into its release gate and test alongside paid preorder on a clean
supported Bagisto host. A cosmetic card or form is not purchase authorization.

| Review | Closure evidence | Carry forward into 2.0 |
| --- | --- | --- |
| 1. Version check must not stop the store | Separate stock-host simulation: storefront and admin render, admin alone sees the warning, and Artisan works. Application log records the version warning. | Unsupported installation may disable the extension, never the host. Warn from the native admin render event. Declare and test supported versions explicitly. |
| 2. Stock product form placement and responsiveness | Browser proof at 375, 768, 1024, 1440 px, native product-info/purchase column, no horizontal overflow and no nested form. Native theme and custom fallback placement are tested separately. | Recheck both the opt-in and preorder entry in the product information column for mobile/desktop and custom theme fallback. |
| 3. Native merchant configuration | POST through native Admin Configuration; verify values, locale/channel behavior, disabled opt-ins, required consent, and retained historical unsubscribe. | Feature settings remain separate; no bypass of a purchase or delivery guard when an option is disabled. |
| 4. Card list and graceful failures | Sparse list and empty list assertions; deterministic JS success, 429/timeout/malformed and stale-render checks. Native backend denies an announced purchase regardless of card presentation. | Public card data stays bounded and serializes JSON lists consistently. Browser failures must not hide normal catalog prices. |
| 5. Cart and Menu coexistence | No Cart, CartItemRepository or Menu rebinding. Competing bindings, flag transitions, configurable/grouped paths, restricted ACL and active navigation regressions. | Use narrow, authorized hooks and avoid runtime-wide replacements; add checks for existing normal checkout and custom roles. |
| 6. Packaging cleanup | Composer manifest check; exported Git ZIP/TAR list tested to exclude internal tools, test files, CI and review evidence while retaining runtime, licences and user-facing docs. | Inspect the actual distributable, not just the working tree; whitelist what a merchant needs. |

The old immediate-failure version guard was present in the previous release, not
a regression introduced by the new checkout. Responsive layout and extension
coexistence are follow-up findings on earlier reviewed areas, not evidence that
all prior fixes failed. Bagisto confirmed the 1.1.1 upgrade and old test suite.

## Evidence on the 1.1.2 candidate

- Fresh, seeded Bagisto 2.5.1 / PHP 8.4 / MariaDB: **54 Pest scenarios / 2,204 assertions**.
- Separate simulation of a host reporting 2.5.2: **3 Pest scenarios / 14 assertions**,
  supported-version source restored after the run. The native storefront, login,
  authenticated dashboard and Artisan worked; guest pages excluded the admin
  warning and the warning was logged. This does not claim support for 2.5.2.
- Stock Chromium measurements at **375, 768, 1024 and 1440 px**: zero overflow,
  real widths equal to the viewport, one native-column form for the announced
  product, and native purchase on the ordinary product.
- Direct JS regression passed for card status and failures. The old v1.1.1
  presence flag, subscriber, campaign and sent delivery all survived the update.
- Composer manifest valid, export exclusions validated with Git archive, Pint
  and PHP syntax lint passed.
