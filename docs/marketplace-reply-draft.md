# Ticket #715665 — local draft, do not send yet

An unreleased revision of `norea/bagisto-announce` has been prepared against a clean Bagisto 2.5.1 / PHP 8.4 / Laravel 13 installation and a separate upgrade scenario from v1.0.0.

The revision repairs the Coming Soon attribute without changing saved product values, supplies standard-theme integration without manual core edits, enforces cart restrictions, adds double opt-in/unsubscribe and transport-based sending status, serializes active campaigns, and follows Bagisto menu/ACL/Concord/form/DataGrid conventions. The local review report includes feature-test output, clean-install/upgrade/rollback results, a browser checkout and real queue-worker delivery into a test SMTP receiver.

Before a release is tagged, please confirm the accepted way to constrain the Bagisto host version. A direct Composer requirement on `bagisto/bagisto >=2.5.1 <2.5.2` fails on ordinary installations without Git metadata because the root package is `1.0.0+no-version-set` and cannot be replaced. The proposed alternative declares PHP/Laravel requirements and the tested Bagisto range in metadata, and checks the actual Bagisto version at runtime. No root-version environment override, wildcard constraint, or artificial `provide`/`replace` is used.

No new tag is available yet. After agreement and owner approval, attach the chosen release tag and final review report before submitting this response.
