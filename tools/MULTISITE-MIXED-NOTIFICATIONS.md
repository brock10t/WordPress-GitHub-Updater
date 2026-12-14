# Multisite mixed-result notifications — 2026-12-13

This audit checks two explicitly registered, network-active plugins in a real main-site cron run, with fresh secondary-site verification. It changes test tooling only; shipped PHP, public documents and the frozen review candidate remain unchanged.

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-network-mixed-new-run \
  --multisite-mixed-only --php 8.2 8.5
```

The container-only Multisite fixture adds `--mixed-updates`. It reuses the actual one-network/two-site installation, full native updater ZIP installation/network activation, distinct network/main/secondary administrator addresses, shared SQL registry and per-scope notification-history sentinels. A second ordinary managed plugin is explicitly registered and network-activated. Both1.0 baselines contain obsolete files; each selected uploaded1.1 ZIP passes the production gates. The unrelated secondary-site plugin and updater remain unchanged.

Four real cron runs per pair exercise success before a restored post-install failure, failure before a later success, notification suppression, and both plugins succeeding on recovery. Core processes both native offers in order. Only the selected item's post-install callback injects a WP_Error; neither the aggregate results nor email groups are synthesized. Exactly one native `mixed` notice must identify the correct success/failure groups, a healthy two-item recovery must produce `success`, and notification opt-out must produce none. Captured mail must go to the distinct network administrator rather than the current site's administrator.

Per-plugin ordinary main-site failure-history entries must follow native clearing/recording behavior while retaining the unrelated sentinel. The secondary site's history and separate network-option history must stay unchanged. Actual active/automatic/network-registry/admin-address choices and full updater/unrelated inventories are preserved. A fresh secondary-site process verifies both plugins' expected executing version and complete installed/restored file inventories, plus shared registrations and activation.

Each successful item gets a real HTTP bootstrap probe on the network main site. The listener's private target marker is checked against actual executed target1.1 code, native SQL scrape-nonce validation, updater loading, target backup and maintenance files, and both advisory leases owned by the parent connection. It does not manufacture scrape results. Final native cron/automatic/advisory locks, both backups, maintenance and temporary files must be clean, and the twicedaily recurrence/future sentinel must survive. Thirteen named mixed phases per runtime pair are required, in addition to the existing native network installation/activation/preparation/cleanup completion checks.

## Listener cache configuration and unresolved observation

The passing mixed audit explicitly starts its private PHP HTTP listener with `opcache.enable=0`. Evidence requires inactive opcode caching and matching request/raw-file/interpreted maintenance timestamps. Native WordPress maintenance and nonce checks remain unchanged.

Default-cache preliminary runs returned HTTP503 before plugin bootstrap during later two-item recovery. Diagnostic evidence showed that the request nonce matched the raw `.maintenance` file, while PHP's interpreted `$upgrading` timestamp did not match that file. This is consistent with stale execution of the dynamic maintenance script; it is an inference, not proof of the cause or of production impact. A cache-disabled rerun is not a fix or acceptance of cache-enabled deployment behavior. That observed configuration remains an explicit open release-readiness item, with the failed reports retained.

Metadata/download HTTP remains mocked; health is actual container loopback, mail is intercepted by `pre_wp_mail` before transport, and actors are anonymous in native core cron. This verifies native Multisite mixed aggregation under the declared listener configuration. It does not certify cache-enabled multi-item health, production web-server/TLS/proxy behavior, Multisite theme rendering, SMTP delivery, visit/OS spawning, scheduled self/second-network contexts, browser/accessibility or crash/failover behavior. Licensing and overall release gates remain open.

Passing audit `/tmp/10t-ms-mixed-20261213-uncached/report.json` completed10 top-level results/all52 named mixed phases on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2. Sixteen native cron runs produced32 item results (20 successful targets/12 restored post-install failures), eight `mixed` and four `success` captured network-admin notices, four notification opt-outs,20 real HTTP bootstrap probes and32 per-plugin code checks in16 fresh secondary-site workers. Every passing HTTP record requires inactive opcode caching and matching raw/interpreted maintenance/nonce state.

Current shared scheduled control `/tmp/10t-ms-mixed-current-control-20261213/report.json` passed5 results/all36 named cron phases on PHP8.5/both cores under the default cached listener with one probe per process. Its records show active OPcache/cached maintenance scripts and matching state for those single probes. An earlier PHP8.2 shared control also passed, but is not double-counted. Both retained audits completed cleanup; independent labeled container/network inventories are empty.

Three default-cache aggregates remain failed: `/tmp/10t-ms-mixed-20261213-first` (three full pairs passed; last pair failed recovery), `...-diagnostic` (503 before bootstrap), and `...-maintenance` (nonce/raw bytes matched, interpreted timestamp differed). Their valid rows do not make those aggregate audits passed. All completed owned cleanup. Assertions interrupted native runs, so those failures are not exception/lock-cleanup acceptance. No maintenance filter, nonce verification, package gate or production PHP was bypassed or changed. The open cache observation is recorded separately in the readiness ledger and is the next investigation.

Both retained passing packages match candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`; all59 public payloads/53 runtime PHP security-and-standards hashes are unchanged. Four fixture files match passing input bytes. PHP lint, Python AST/help/invalid-mode guards and diff/local-planning exclusions passed. Unchanged standalone/single-site suites were not repeated; shared Multisite scheduling was regressed. Source/candidate-sidecar readiness records329 top-level passing results, excludes failed aggregates, and retains publication_allowed=false/license pending. No external test bump, commit, tag or publication occurred.

## Subsequent cache investigation

The paragraphs above describe the original329-result checkpoint. [Native maintenance cache investigation](MAINTENANCE-CACHE.md) now reproduces the stale timestamp without loading the updater and records a full passing cache-enabled comparison with `opcache.revalidate_freq=0`. The original default-interval failures remain failed; that deployment scope is still open. Current readiness records345 passing top-level results.
