# Automated release gate (2026-12-18)

Ran `bash tests/Release/run.sh` on a clean Bagisto 2.5.1 archive, PHP 8.4.29, Laravel 13.39.0 and a disposable MariaDB 11.4 container. Only the extension entry changed in the host lock; neither the storefront nor a real mail service was contacted. The receiver listened on loopback only. A negative-control exception was required to produce a failing exit status.

```text
versions : * 1.0.0+no-version-set
PASS: Bagisto runtime and development lock entries are unchanged.
PASS: clean package discovery, schema, attributes, and no copied host views.
PASS: standalone test failure propagates a nonzero exit status.
  Tests:    25 passed (1978 assertions)
  Duration: 9.55s
PASS: syntax lint for 84 PHP files.
PASS: real worker delayed retry after SMTP refusal; no false Sent.
PASS: real SMTP retry delivered exactly once, including a duplicate job.
PASS: package tables rolled back; optional attribute removal preserved products and statuses.
PASS: Bagisto bootstraps cleanly after Composer removal.
PASS: Bagisto runtime and development lock entries are unchanged.
PASS: v1.0.0 fixture created.
PASS: active legacy campaign blocks migration before schema or campaign changes.
PASS: attribute ID, product values, subscriber identity/name/locale/sent date retained; legacy consent remains unconfirmed.
PASS: attribute ID, product values, subscriber identity/name/locale/sent date retained; legacy consent remains unconfirmed.
PASS: orphan row blocked migration before schema changes; row was preserved.
PASS: attribute ID, product values, subscriber identity/name/locale/sent date retained; legacy consent remains unconfirmed.
PASS: clean package discovery, schema, attributes, and no copied host views.
PASS: Bagisto runtime and development lock entries are unchanged.
PASS: clean install, feature suite, uninstall, legacy upgrade, rollback/reapply and both migration preflights.
```

The previous [storefront retest](marketplace-follow-up-2026-12-18.md) covers browser interaction and the Bagisto core dependency advisories. This gate was run locally; the GitHub Actions workflow points to the same entry point but has not been run on GitHub.
