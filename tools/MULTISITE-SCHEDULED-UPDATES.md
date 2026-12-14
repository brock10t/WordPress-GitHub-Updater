# Native Multisite scheduling and network notices — 2026-12-13

This follow-up audits actual scheduled updates on one real private network with a main site and a secondary site. It changes test tooling only; shipped PHP, public documentation and the frozen candidate remain unchanged.

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-network-cron-new-run \
  --multisite-scheduled-only --php 8.2 8.5
```

The existing container-only network fixture adds `--scheduled-updates`. It installs the complete updater ZIP through native WordPress, network-activates it, creates the secondary site, explicitly registers a synthetic network-only managed plugin plus an unrelated plugin, and preserves actual network/site activation and automatic choices. The managed plugin starts at1.0 with an obsolete baseline file; its uploaded1.1 ZIP retains its network requirement. The unrelated plugin is site-active only on the secondary site. The updater itself is not replaced.

Network admin, main-site admin and secondary-site admin emails are deliberately distinct private `.invalid` addresses. Actual network options hold automatic choices and shared registry; local options must not acquire registry copies. An unrelated main-site failure-email history entry, a secondary-site history sentinel and a network-option history sentinel are prepared separately. Native email must go to the network admin address while using the main site's ordinary failure-history option; other histories remain untouched.

| Scheduled case | Required native outcome |
| --- | --- |
| Healthy main-site run | Native full update run, exact1.1 files, healthy real HTTP probe and network-admin success notice |
| Fatal main-site run | Actual managed network-plugin callback fatal, native successful rollback to full1.0 baseline and network-admin failure notice |
| Healthy recovery | Fresh restored baseline, successful retry, cleared managed failure history and success notice |
| Notifications disabled | Successful update and health probe, with native plugin-notification filter suppressing mail |
| Automatic opt-out | Network-option view excludes managed plugin despite secondary-site opt-in; no update, probe, completion notice or mail |
| Secondary-site run | Real local cron event dispatch/rescheduling, with core's main-site guard preventing update attempts, automatic completion or mail |

Each run persists an overdue twicedaily `wp_maybe_auto_update` event and a future sentinel in only its owned site's cron option, clears the actor to user0, and invokes actual core `wp-cron.php` in an isolated local scope. The dispatcher runs the unmodified `wp_maybe_auto_update`/`WP_Automatic_Updater::run` path. A guarded shutdown finalizer requires explicit completion, native event recurrence, sentinel preservation and released doing_cron/auto_updater locks. Neither operating-system nor visit-triggered scheduling is claimed.

A separate PHP loopback listener validates core's real SQL-backed scrape key/nonce and loads the network main site. The managed plugin records its executed1.1 version; its listener-only fatal flag throws during `plugins_loaded` after core has registered its scraper. This is a real callback fatal, not a fabricated HTTP response or proof about the earliest network-plugin include failures. HTTP evidence requires native scraping, actual error type, updater loading, main-site/network identity, backup/maintenance presence and both advisory leases owned by the parent connection. Healthy and failed requests use the same validated ZIP bytes.

All cases verify full resulting baseline/target inventory; preserved updater/unrelated code, network/site choices, admin addresses and shared registry; native deferred lease ownership; and final locks, temporary files, backup and maintenance cleanup. A separate process then boots the secondary site, executes its active network/unrelated plugins at the expected versions and checks the shared files/registry. SMTP is never called: native email types, plugin/version/body and distinct recipient are observed before `pre_wp_mail` intercepts delivery with simulated success.

Cron/email writes are permitted only in this container-owned scheduled CLI mode. HTTP processes and previous audit modes retain their pre-bootstrap write guards. Metadata/downloads are mocked, health HTTP is real local transport, actors are process-local and caches are default nonpersistent with actual SQL transients. Original source-install snapshots are checked before owned-table cleanup; no host mounts, published ports or host database experiments occur.

This covers a single network's main/secondary-site policy and ordinary network-active managed-plugin updates, not a second network's scheduler, scheduled self-replacement, mixed-result notifications, Multisite theme/front-page rendering, real SMTP, visit/OS spawning, production DNS/TLS/proxies, browser/accessibility or cache/router/concurrency/crash/failover variants. Those and licensing remain separate readiness gaps.

Audit `/tmp/10t-ms-scheduled-20261213-first/report.json` passed10 top-level results/all72 named cron-fixture phases on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2. It verifies24 native cron dispatches,16 update attempts,12 successful replacements, four actual callback-fatal rollbacks/recoveries, four automatic opt-outs and four secondary-site skips. Sixteen real HTTP probes and24 fresh second-site checks passed. Core constructed12 captured notices to the distinct network administrator (eight success/four failure); four successful notification-disabled updates sent none. Main-site, secondary-site and network history sentinels retained their expected scope.

Existing ordinary Multisite manual/automatic/bulk regression `/tmp/10t-ms-scheduled-ordinary-control-20261213/report.json` passed5 top-level results on PHP8.2/both cores:24 operation cases and24 fresh second-site checks. Both audits report complete owned-table/container cleanup, independently confirmed by empty labeled resource inventories. No failed aggregate occurred in this follow-up.

Both packages match frozen candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`; all59 public payloads/53 shipped PHP security-and-standards hashes are unchanged. Four fixture files match authoritative input bytes. PHP lint, Python AST/help/invalid-mode guards and diff/local-planning exclusion checks passed. Unchanged standalone/single-site suites were not repeated; the shared Multisite bootstrap/lifecycle path was regressed. Source/candidate-sidecar readiness records299 top-level results while retaining publication_allowed=false/license pending. No external test version bump, commit, tag or publication occurred.
