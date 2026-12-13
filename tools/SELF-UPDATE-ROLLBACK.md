# Automatic self-update failure and recovery — 2026-12-13

This is a follow-up verification record for the frozen v1.0.0 review candidate. No shipped PHP, public documentation or candidate ZIP bytes changed. The package's earlier verification text predates this follow-up; the source readiness ledger records current evidence. Update public coverage notes when a new candidate is assembled after outstanding decisions.

Run the existing private matrix with a new output directory:

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-self-rollback-new-run \
  --self-rollback-only --php 8.2 8.5
```

`native-self-update.php` now supports `automatic-fatal`, `automatic-loopback` and `automatic-install-failure` alongside the existing manual/failure/automatic-success modes. Each failure run uses separate processes to prepare the private active0.0.9 baseline, attempt the automatic update, freshly load the restored baseline, retry without the injected fault, freshly load the successful1.0.0 target and clean up. All workers require explicit completion markers.

| Failure | Expected native evidence |
| --- | --- |
| Mocked fatal health result | Native successful-fatal-rollback status; one health request while backup, maintenance and both leases exist |
| Mocked loopback transport failure | Native successful-fatal-rollback status; same protected health/backup lifetime |
| Injected post-install failure | Exact injected error; no automatic health request; complete baseline restored |

All three cases check the entire baseline tree hash, including the obsolete fixture file and baseline marker/header. A fresh request must execute that restored baseline, load its coordinator/admin/update/guard hooks, retain the unrelated SQL registration and recover the healthy native self offer without downloading a package. The subsequent healthy automatic retry must match every target ZIP byte, remove the obsolete file, load fresh target code and report native no_update. Active/automatic choices and canonical registry/cron/email/source snapshots remain unchanged through the existing pre-bootstrap guards. Native backup/maintenance/temp and advisory locks must be cleaned after callbacks.

The initial eligibility opt-out and explicit opt-in checks remain active. Each pair also reruns the automatic-success control. The added modes are test fixtures, not new updater settings.

All22 top-level audit results passed on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5:12 exact-baseline automatic rollbacks,12 fresh restored-baseline loads,12 successful healthy automatic recoveries/fresh target loads and four automatic-success controls. A separate existing self-update audit on PHP8.2.36/both cores passed16 results, including52 manual failure/absence profiles, manual replacement and automatic-success controls. This verifies the shared fixture's old manual path after the extension.

Evidence: `/tmp/10t-self-rollback-20261213-first/report.json` and `/tmp/10t-self-rollback-manual-control-20261213/report.json`. Both report complete cleanup. Their packages match the original candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e` exactly. The existing candidate is preserved; nothing was tagged, committed or published by this work.

These are actual native single-site filesystem/database/rollback APIs with synthetic packages, process-local preference/cache/actor views and mocked health/download/metadata responses. They do not establish real HTTP health, historical/public self-update behavior, scheduled cron/email execution, Multisite replacement/rollback or persistent-cache/router/crash/failover correctness. Licensing is still awaiting the owner's answer. The overall release remains blocked.
