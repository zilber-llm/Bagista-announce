# Bagisto Announce release policy

The Quality Gate in `tests/QualityGate` is a first-class, independently maintained release-control subsystem. It applies to every patch, feature and major release (including paid preorder when introduced).

Before a tag, release upload, Marketplace submission or production installation of a candidate:

1. Keep all existing tests and historical counterexamples. A new review finding must add a regression and a generalized invariant. Do not weaken tests, suppress failures, silently skip suites or substitute a new implementation in a historical run.
2. Commit the exact candidate and execute `bash tests/QualityGate/run.sh` with an accurate `QUALITY_ATTESTATION` matching that commit and exported archive. Automated CI `quality-gate` must also pass before merging/releasing. Do not interpret an infrastructure failure, missing observation, or red historical test without its counterexample as success.
3. Keep the underlying Bagisto source unchanged; verify native integrations on a disposable shop and check actual exported bytes, migration/rollback, ordinary workflows and failure scenarios. Run tests only on synthetic data.
4. Review all new locale semantics and developer conventions; record actual evidence. Never fabricate attestation or claim Marketplace approval before confirmation.
5. A changed candidate invalidates prior evidence. No release without passing both automated and manual review gates. See `docs/quality-gate.md`.
