# Native mixed-result automatic notifications — 2026-12-13

This follow-up tests two explicitly registered, active plugins in each real single-site cron run. It adds test tooling and verification records; shipped PHP, public documents and the frozen review candidate remain unchanged.

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-mixed-notices-new-run \
  --mixed-notifications-only --php 8.2 8.5
```

The existing container-only single-site fixture adds `--mixed`. It natively installs/activates the full updater ZIP and prepares the usual owned WordPress tables, private classic theme and published post. A separate prepare worker creates, activates and registers a second managed plugin through production APIs, then snapshots the actual SQL registry, automatic and active choices. An unrelated registered/active plugin remains unchanged. Both managed plugins begin at1.0 with obsolete files, and each uploaded1.1 ZIP passes the full production identity/runtime/archive/content/destination/staging gates.

Core's actual persisted twicedaily event, `wp-cron.php`, `wp_maybe_auto_update` and `WP_Automatic_Updater::run` process both offers in native order. The first managed item is named before the second; different cases change which one fails, rather than rewriting the native update results or email inputs.

| Case | Native outcomes and notification |
| --- | --- |
| Success before failure | First plugin reaches1.1; second's injected post-install WP_Error restores its entire1.0 baseline; one `mixed` notice |
| Failure before success | First plugin rolls back to1.0; the later second item still succeeds at1.1; one `mixed` notice |
| Notifications disabled | One success/one restored failure; native notification filter suppresses the aggregate notice |
| Healthy recovery | Both plugins reach1.1; one native `success` notice and both managed failure-history entries cleared |

The failure injection returns an error after installation rather than fabricating a result list. Core's automatic-completion hook must contain both real per-item results in order, with the exact injected error on the failed item and true on each successful one. Native email groups must identify the correct successful/failed basenames; the body and captured `wp_mail` call must name both plugins and the target version. Exactly one aggregate notice is allowed, and the notification-disabled case must send none. `pre_wp_mail` intercepts every message before transport and simulates acceptance; no SMTP or mailbox delivery is claimed.

Per-plugin notification history must retain an unrelated sentinel, record only the failed plugin when notifications are enabled, follow core's clearing behavior during successful installation, and end with no managed failure markers after recovery. The disabled case checks actual native history behavior rather than inventing a stored failure entry when core never sends a notice.

Every successful item performs a separate real loopback WordPress request, native SQL scrape-nonce validation, front-page query and classic-theme render. A private target marker identifies the item to the listener; evidence must independently show that target's actual1.1 PHP code executed, its native backup exists, the parent owns both advisory leases, and the post/footer completed. There is no manufactured scrape response. Failed post-install items must restore their complete baseline inventory, including obsolete files. Fresh workers verify both plugins' active code and exact installed/restored files after every case.

The complete run must preserve canonical SQL active/automatic/registry/theme/URL choices, unrelated/updater/theme bytes, native recurrence and a future sentinel. Native cron/automatic locks, both plugins' backups, maintenance and temporary files must be cleaned. Sixteen named install/register/prepare/reset/run/fresh/cleanup phases per pair are mandatory.

This is single-site mixed aggregation with two directory-based registered plugins, synthetic uploaded releases, mocked metadata/downloads, real local health transport and intercepted native mail. Multisite mixed results, mixed plugin/theme or provider combinations, actual SMTP/visit/OS scheduling and broader deployment/browser/public-historical release contexts remain separate gaps. Licensing and overall release readiness remain open.

Final `/tmp/10t-mixed-notices-20261213-final/report.json` passed10 top-level results/all64 phase markers on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2. Sixteen actual cron runs produced32 item results:20 successful target replacements and12 post-install failures with exact restored baselines. Core constructed eight `mixed` and four `success` notices; four notification-disabled runs produced none. Twenty actual HTTP probes rendered the complete frontend and checked executing target1.1 bytes/backup/leases. Sixteen fresh workers checked both plugins (32 code/version/inventory checks).

The shared existing scheduled regression `/tmp/10t-mixed-scheduled-control-20261213/report.json` passed5 results/all54 phases on PHP8.2/both cores, including prior health-failure, invalid-package, suppression and opt-out behavior. Both audits completed cleanup, independently confirmed by empty labeled Docker resource inventories. The known PHP8.5/WP6.6 nonfatal frontend deprecation remains outside any warning/deprecation-free claim.

Preliminary `...-first` and `...-diagnostic` mixed audits are failed, not passed: pre-install failure injection led core to probe the unchanged failed item without a backup, reproducing the native null-result/baseline-probe behavior documented in SCHEDULED-UPDATES.md. The final cases use post-install error/rollback to verify explicit per-item WP_Error alongside another success. No production gate/result or native email grouping was changed. Both failed environments completed owned cleanup; interrupted fixture assertions are not crash/exception lock-cleanup proof.

Final/control builds retain candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`; all59 public payloads/53 runtime PHP security-and-standards hashes are unchanged. Five fixture files match authoritative input bytes. PHP lint, Python AST/help/invalid-mode guards and diff/local-planning exclusions passed. Unchanged standalone/Multisite suites were not repeated; shared single-site scheduling was regressed. Readiness source/candidate sidecar now record314 top-level results and retain publication_allowed=false/license pending. No external test bump, commit, tag or publication occurred.
