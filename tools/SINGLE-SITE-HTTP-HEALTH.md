# Single-site managed-plugin HTTP health — 2026-12-13

This audit extends real HTTP health verification to ordinary registered plugins on single-site WordPress. Test tooling only changes; shipped PHP, public documentation and the frozen v1.0.0 candidate remain unchanged.

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-single-http-new-run \
  --single-http-health-only --php 8.2 8.5
```

The new container-only `native-http-single.php` creates a private shadow core/content tree and random owned database prefix. It checks for an empty prefix before claiming table ownership, installs real WordPress, natively installs the complete updater ZIP while inactive, and explicitly activates the updater, managed test plugin and unrelated plugin. The next process registers both ordinary plugins through production `Registry`; actual SQL options hold activation, automatic choices and non-autoloaded registry records. The original container core's complete options snapshot must remain unchanged and only owned tables are removed. Host installations are never used.

The managed plugin starts with1.0 main/data files and an obsolete PHP file. Its uploaded ZIP contains1.1 main/data bytes and an actual PHP fatal branch enabled only by a listener-specific test constant. Every native update runs the production metadata/download/archive/content/header/runtime/destination/staging/coordination gates. Metadata/download HTTP is mocked; health transport is real. Opt-out must reject download before each explicit opt-in.

| Operation | Required evidence |
| --- | --- |
| Healthy update | Actual loopback WordPress request executes1.1 plugin code and the updater; native success, exact new file inventory and obsolete-file removal |
| Fatal update | Actual updated-plugin exception produces native PHP fatal scrape output; successful native rollback restores every baseline file |
| Fatal recovery | Fresh process executes restored1.0 and checks baseline bytes; a healthy automatic retry succeeds and a fresh process executes1.1 |
| Refused connection | Listener passes TCP readiness, then is terminated just before native `wp_remote_get`; actual client reports `http_request_failed`, without fabricated WP_Error or HTTP response; native successful rollback restores baseline |
| Transport recovery | Fresh restored-baseline check, healthy retry and fresh1.1 execution |

Each operation owns an ephemeral127.0.0.1 PHP listener inside its runtime container. The shared worker/listener bootstrap uses real database-backed scrape transients, so core must validate the actual cross-process scrape key/nonce. WordPress emits the response markers itself. The listener records target code execution, real PHP error type, native scraping, maintenance/backup presence, and both advisory leases held by the parent database connection. Healthy requests also load the updater coordinator. The fatal managed plugin runs before later active plugins, so coordinator loading is not required after that fatal.

Canonical SQL activation/automatic/registry/cron/email/home/siteurl values, unrelated plugin bytes and the complete updater file inventory must remain unchanged. Write guards precede bootstrap; cron/email writes and outbound HTTP/mail are suppressed except controlled metadata/download mocks and the exact private health URL. A deferred shutdown observer checks lease retention; final locks, maintenance, backup and temporary files must be gone. All15 install/register/operation/fresh/reset/cleanup phase markers per pair are required, preventing early zero-exit workers from passing.

This is actual WordPress bootstrap, database, filesystem, upgrader/automatic/rollback, native HTTP and fresh PHP code execution. The probe loads active plugins through wp-load; it does not run a full front-page query/theme render. Actors are process-local, cache is the default nonpersistent object cache with real SQL transients, metadata/downloads remain mocked, and no browser, production DNS/TLS/proxy, scheduled cron/email, persistent-cache/router/concurrency/crash/failover or public/historical self-update claim is made. Those release gates and licensing remain open.

Final `/tmp/10t-single-http-20261213-final/report.json` passed all10 top-level results/all60 phase markers on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2. Twenty native health attempts yielded12 healthy plugin bootstraps, four actual updated-plugin fatals and four actual refused connections. All eight failures restored exact baseline files; all eight retries succeeded. Twenty fresh workers verified target or restored active code. Each pair retains four structured HTTP records and one actual transport-error record. All owned tables/files/listeners and Docker resources were cleaned, with independent empty label inventories.

The initial `/tmp/10t-single-http-20261213-first` audit also passed10 results; code review then moved the table-ownership claim after the empty-prefix check to protect a theoretical prefix collision. The final full rerun contains that safeguard and is the authoritative recorded checkpoint. No failed aggregate occurred. The initial exploratory audit is not double-counted in readiness totals.

The final build matches candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`; all59 public payloads and53 runtime PHP hashes match source/security/standards inventories. All four fixture files match the final input archive exactly. PHP lint, Python AST/help/invalid-mode guards and diff/exclusion checks passed. Existing shared runtime fixtures were not modified; unchanged standalone/Multisite suites were not repeated for this additive test mode. Source/candidate-sidecar readiness now records254 top-level results while retaining publication_allowed=false. No license was assumed, external version bump needed, or commit/tag/publication performed.
