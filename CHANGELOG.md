# Changelog

## 1.1.2

See the [release notes](docs/releases/1.1.2.md) for compatibility, storefront, packaging and upgrade notes.

## 1.1.1

See the [release notes](docs/releases/1.1.1.md) and [second-review acceptance matrix](docs/marketplace-second-review.md).

## 1.1.0

See the [release notes](docs/releases/1.1.0.md) for the merchant-facing changes and upgrade guidance.

- Repair the Coming Soon attribute while preserving existing product values.
- Integrate Notify Me with the standard Bagisto 2.5.1 product page and catalog cards.
- Block Coming Soon purchases, including composite selections.
- Add confirmed subscriptions, unsubscribe links, rate limits and saved recipient locales.
- Record transport-confirmed sends and prevent concurrent campaigns and ordinary retry duplicates.
- Adopt Bagisto ACL, Concord, repository, form and DataGrid conventions.
- Include all 23 supported locales and feature/integration test evidence.

Validation: [25 feature tests and 1,978 assertions](docs/review-evidence/release-lifecycle-2026-12-18.md), plus clean install, uninstall, upgrade from 1.0.0, rollback/reapply, negative migration checks, worker retries after SMTP refusal, Composer validation, PHP lint and Pint. The [storefront retest](docs/review-evidence/marketplace-follow-up-2026-12-18.md) also covers browser interaction.

Marketplace clarification: the supported host version is declared in package metadata and enforced at runtime. The two storefront overrides use the shop namespace; Notify Me uses a render event.

## 1.0.0

Initial published version.
