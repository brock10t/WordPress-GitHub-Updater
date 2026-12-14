# Native scheduled single-site updates and notifications — 2026-12-13

This audit exercises core's persisted recurring cron event, actual `wp-cron.php` dispatcher, `wp_maybe_auto_update`, full `WP_Automatic_Updater::run`, real HTTP health and native email construction. It changes test tooling only; shipped PHP, public documentation and the frozen candidate remain unchanged.

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-scheduled-updates-new-run \
  --scheduled-updates-only --php 8.2 8.5
```

The existing container-only single-site fixture accepts `--scheduled`. Only this mode's private CLI worker permits actual cron and notification-history writes. The web health process and other test modes retain their existing write guards. Canonical activation, automatic choices, registry, URLs and theme choices remain guarded and unchanged; cron/email state has its own explicit outcome assertions. The original container core's full options snapshot and the host installations remain untouched.

Each scheduled case deliberately prepares only its randomly prefixed private cron option, persists an overdue twicedaily `wp_maybe_auto_update` event and a future sentinel, clears the process-local user to anonymous, and invokes core's actual cron entrypoint. The core include has a separate local scope so its `$result` variables cannot overwrite fixture result observations. Because wp-cron exits, a guarded PHP shutdown finalizer verifies explicit case completion before allowing the parent to count the worker as successful. It requires one dispatch of the native hook, the future twicedaily recurrence, preservation of the sentinel and release of core's doing_cron and auto_updater locks.

| Case | Required native result and mail behavior |
| --- | --- |
| Healthy | Exact target installed; complete real HTTP front page; one success notice |
| Fatal | Actual updated-plugin fatal; exact baseline rollback; one failure notice |
| Repeat fatal | Same actual health failure and rollback; another native failure notice, as explained below |
| Fatal recovery | Healthy target/front page; success notice and cleared managed failure-history entry |
| Invalid ZIP | Production pre-download validation captures ZIP error; unchanged baseline; failure notice |
| Repeat invalid ZIP | Same rejection/baseline; native duplicate-failure suppression sends no notice |
| Package recovery | Healthy target/front page; success notice and cleared managed history |
| Notifications disabled | Successful scheduled update/front page; native notification filter suppresses mail |
| Automatic opt-out | Full cron run skips the managed update; no package, health request or mail |
| Opt-in recovery | Later scheduled run succeeds and sends its native success notice |

Notification types and plugin/version/body data are observed through core's email filter; `pre_wp_mail` captures the native recipient/subject/message and returns success without delivering anything. An unrelated failure-history entry must survive every case. The captured recipient must be the private site's admin email. SMTP, mailbox delivery, debug mail and translations are outside this audit; core/theme/translation update offers are empty mocks.

Two native behaviors matter for these expectations. Both core versions' `Plugin_Upgrader::upgrade` remove a prior failure-history entry after successful file installation, before the later fatal-health rollback, so repeated health failures can send another notice. Pre-install failures retain that entry and are suppressed for the same target version. Also, a denied download can leave the upgrader's native result null; core then probes the unchanged baseline. The fixture requires the actual captured ZIP error, the null native result, baseline1.0 execution, no installation backup, intact files and protected maintenance/leases. It does not turn that native baseline probe into a successful installation or fabricate an error result.

Every attempted replacement still runs the production registration/release/download/archive/header/runtime/destination/staging gates, real SQL scrape-nonce validation, real frontend/theme health, advisory-lock/backup/maintenance checks, complete installed or baseline inventories and fresh code verification. Native pre-download error observation returns its input unchanged. Metadata/download HTTP is mocked, health is private loopback, actors are anonymous during cron and the default nonpersistent object cache uses actual SQL transients. Mail never leaves the container.

The entrypoint is invoked directly with a deliberately due persisted event; wall-clock waiting, visit-triggered spawn_cron, OS/service scheduling and FastCGI response behavior are not proven. Multisite cron/network notifications, mixed-result mail, live SMTP, public/historical self baselines and deployment/browser/transport variants remain separate gaps. This is native single-site scheduler execution and mail handoff coverage, not complete operational release certification. Licensing remains pending.

Authoritative audit `/tmp/10t-scheduled-updates-20261213-third/report.json` passed10 top-level results/all108 phase markers on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2. It verifies40 actual cron dispatches,36 update attempts (20 successful targets, eight exact health rollbacks, eight package rejections), four automatic opt-outs,12 healthy group recoveries and40 fresh code checks. Core constructed28 captured notices (16 success/12 failure); four repeated pre-install failures and four notification-disabled successes produced no notice. Thirty-six real HTTP probes include28 complete page renders, eight of those against unchanged baseline files following package rejection.

Final shared direct-frontend regression `/tmp/10t-scheduled-frontend-final-control-20261213/report.json` passed5 results/all40 phases on PHP8.2/both cores. Both completed cleanup, independently confirmed by empty Docker label inventories. The earlier direct control also passed but is not double-counted. The previously recorded nonfatal PHP8.5/WP6.6 frontend deprecation remains outside any deprecation-free claim.

Four preliminary aggregates are failed, not passed: `...-first` and `...-diagnostic` incorrectly expected repeated health-failure mail suppression; `...-final` incorrectly expected no native baseline probe after denied download; `...-second` reached automatic opt-out but core's file-scope `$result` assignment overwrote the harness observation. The corrected entrypoint has isolated local scope; notification/probe assertions now match both target core versions without changing production behavior. All failed audit environments completed owned-table/container cleanup. Assertions that interrupted a native run are not proof of core lock cleanup on exceptions; crash/exception/failover coverage remains open.

Final/control packages retain SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`; all59 public payloads/53 runtime security-and-standards hashes are unchanged. Six fixture files match authoritative input bytes exactly. PHP lint, Python AST/help/invalid-mode guards, diff and local-planning exclusions passed. Unchanged standalone/Multisite suites were not repeated; the extracted shared finish checks were verified by the direct frontend control. Source/candidate-sidecar readiness records284 top-level results and keeps publication_allowed=false/license pending. No external test version bump, commit, tag or publication occurred.
