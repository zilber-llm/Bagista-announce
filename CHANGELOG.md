# Changelog

## 1.1.0-dev — unreleased

Status: work in progress. This version has not been published or tagged.

- Repair the Coming Soon attribute while preserving existing product values.
- Integrate Notify Me with the standard Bagisto 2.5.1 product page and catalog cards.
- Block Coming Soon purchases, including composite selections.
- Add confirmed subscriptions, unsubscribe links, rate limits and saved recipient locales.
- Record transport-confirmed sends and prevent concurrent campaigns and ordinary retry duplicates.
- Adopt Bagisto ACL, Concord, repository, form and DataGrid conventions.
- Include all 23 supported locales and feature/integration test evidence.

Validation: 24 feature tests, 1969 assertions; Pint, PHP syntax checks and Composer validation passed. Clean installation, upgrade, rollback, removal, browser checkout and SMTP failure/retry were checked on disposable hosts.

Pending release decision: agree with Bagisto on the host-version constraint. Requiring the root `bagisto/bagisto` package directly fails for ordinary installations without Git version metadata; the working implementation uses declared compatibility metadata and a runtime check.

## 1.0.0

Initial published version.
