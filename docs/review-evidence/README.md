# Evidence index

See the [automated release gate](release-lifecycle-2026-12-18.md) and the [18 December retest](marketplace-follow-up-2026-12-18.md) for the updated Marketplace candidate. The earlier outputs below were captured on the disposable local hosts described in [the review report](../marketplace-review.md). ANSI colour codes and trailing display whitespace were removed and local extension paths normalized to `/path/to/extension`; application outcomes are retained. Empty `diff-check.log` means the check succeeded.

- `pest.log`, `pint-check.log`, `php-lint.log`, `composer-validate.log`, `diff-check.log`: final checks.
- `composer-root-probe.log`: expected failure when the extension requires the root Bagisto version; `composer-runtime-guard-probe.log`: successful resolution with the current alternative.
- `clean-core-*`, `package-migrate.log`: clean installation.
- `upgrade-*`, `orphan-preflight.log`: real v1.0.0 upgrade, rollback/remigrate, data comparison and orphan preflight.
- `uninstall-*`: полный uninstall на отдельной копии; `uninstall-check.php.txt` — фактически выполненный проверочный скрипт.
- `concurrent-a.log`, `concurrent-b.log`: simultaneous campaign requests; rejected process exits 3 by design.
- `worker-confirmation.log`, `worker-campaign.log`, `repeated-campaign.log`: SMTP success and duplicate job execution.
- `worker-smtp-*`, `real-retry-*`, `mailpit-summary.json`: real SMTP refusal, no false Sent, delayed retry success and localized email inspection.

Signed links, private keys, mail bodies and database dumps are not included. The addresses appearing in these outputs are synthetic test data.
