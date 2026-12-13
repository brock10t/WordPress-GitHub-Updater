# Development

Contributor workflow, tests, verification limits and release packaging. See [README](README.md) for quick setup, [User guide](USER-GUIDE.md) for detailed usage, [Architecture](ARCHITECTURE.md) for implemented internals and [Design](DESIGN.md) for planned installation behavior.

## Verification status and release gaps

Milestones 1–7 are complete under their recorded acceptance scopes. This is not release certification: the remaining runtime, browser and update/rollback matrix below is still required. Later sections record individual checkpoints; earlier statements of pending work apply to those checkpoints, while this table and the final milestone audits describe current coverage.

| Area | Recorded evidence | Still required |
| --- | --- | --- |
| Normal single-site installation | Native local-ZIP installation, exact release file hashes, inactive-after-install, activation, fresh-process hooks, deactivation and fresh inactive bootstrap on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 | Authenticated browser upload/activation; final v1 release artifact |
| Recognition and safeguards | Real PHP8.2–8.5 / WordPress6.6 and7.1.5 activation, fresh bootstrap, SQL registry, metadata offer and package gates; real PHP8.1/WordPress6.5 native rejection and forced-active safeguards | Future runtime releases and alternate configurations |
| Multisite ZIP installation | Native Network Admin local-ZIP install, exact full bytes, inactive-after-install, network activation/fresh loading on two sites, network deactivation and fresh inactive checks on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5; nonempty shared registry/site activation/automatic choices preserved | Browser upload/network activation, alternate filesystems, final v1 artifact and Multisite updating/rollback |
| Multisite activation | Real updater enforcement plus managed normal/network-only plugins, site/network role and policy cases, fresh bootstraps, preference preservation and active/inactive Network-transition preflight | Authenticated browser workflows, successful MS updates/automatic/bulk/rollback, persistent caches and additional runtime/configuration combinations |
| Existing-plugin registration | Real SQL/fresh-process active/inactive/pending registration,15 rejected submissions plus target-bound removal nonce per runtime pair; pending diagnostics, orphan retention/removal and unchanged files/native choices; two-network administration regression on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 | Authenticated browser submission/session workflows and alternate cache/DB configurations |
| Registry administration | Native single-site handlers/rendering/nonce/persistence checks and user-reported manual verification; real two-network management/shared-registry SQL flow | Authenticated browser/accessibility, persistent caches and contention/router variants |
| Metadata and ZIP gates |25 focused failure suites on PHP8.2.36/8.5.13; actual malicious ZIP fixtures, bounded-memory/missing-zlib subprocesses; native active-state stale-offer API/schema denial and cooldown retry suppression on WordPress6.6/local7.1.5 | Alternate runtime/extractor/cache/DB configurations; source review alone is not runtime evidence |
| Public updating | Actual public test v1.0.0 → v1.0.1 in an isolated native copy; every installed file hash matched ZIP payload; actual current plugin left unchanged | Real browser update interaction and live public self-update releases |
| Self-updating | Complete packaged active manual and automatic replacement from synthetic0.0.9 to0.1.0, automatic opt-out/mocked health, exact bytes, SQL/choice preservation, fresh bootstrap and26 native failure/absence/recovery cases on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 | Public/historical baseline, browser/Multisite self updates, automatic self-update failure/rollback and real HTTP health |
| Native presentation | Actual server-rendered update row and full version-details dialog with public metadata | Browser/JavaScript/HTTP administration interaction |
| Manual, automatic and bulk updates | Four native manual replacement/failure cases, nine automatic policy/rollback and ten mixed-source bulk cases on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5; exact bytes/choices/resources checked, all HTTP mocked | Real active-plugin HTTP health checks, browser toggle persistence, cron scheduling/email aggregation and real Multisite |
| New installation | Eight focused suites on PHP8.2.36/8.5.13; all23 native install/admin scenarios plus fresh-request Network Admin review/confirmation on each PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pair; user-reported public URL inspection, accepted review, installation, automatic registration and separate activation in /var/www/wordpress.develop | Broader browser/accessibility/negative interaction checks, additional Multisite update/rollback coverage |

The CLI selected FTP on the actual development installation, and its real plugins root is not writable by that CLI user. Read-only native tests confirmed those restrictions; they did not change filesystem configuration or permissions. Successful native replacement fixtures explicitly use direct access in owned temporary trees. The user subsequently reported successful web installation in a separate installation; its filesystem configuration and runtime versions were not supplied.

Existing integration results assume a stable primary database and cooperative writers. They do not prove crash-safe atomicity, failover recovery or correctness against privileged uncoordinated PHP. The shared-registry Multisite acceptance criterion passed real SQL/runtime checks across two networks and three sites. Do not treat that administration evidence as proof of Multisite updating/rollback. The runtime matrix below separately verifies minimum-version execution.

## Disposable runtime matrix

Run the opt-in harness with an accessible rootless Docker daemon:

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-runtime-matrix-new-run
```

The output directory must be new. `--context` defaults to `rootless`; `--php 8.2 8.1` selects a smaller run. Docker images are development tools, never plugin dependencies. Cached official WordPress/PHP images and MariaDB10.11 are used by immutable image ID; missing tags are pulled. The report records image digests and exact runtime versions. WordPress6.6/6.5 archives are downloaded from wordpress.org and every official file checksum is verified. The current core is copied from the supplied installation's public core files only; it is recorded as a local source, not independently authenticated upstream.

Containers use an internal network, a disposable MariaDB data directory and temporary filesystems. No host directories, database configuration or ports are mounted/published. Only public core, the plugin, PHP tests and the review ZIP enter the containers. The harness supplies fresh private configuration, credentials and databases; HTTP/mail are mocked or blocked. Label-checked cleanup removes only this run's containers and network, including on ordinary failures. Reports and logs remain in the private output directory. Abrupt process termination can require manual removal of the exact labelled resources named by `run_id`; never use broad pruning.

Verified on 2026-11-29:

| PHP | WordPress | Execution |
| --- | --- | --- |
|8.2.36,8.3.37,8.4.28,8.5.13|6.6 and local7.1.5|All46 standalone runners on each PHP branch; native activation/fresh hooks, real SQL registration/removal, native metadata offer and complete self-package gate on each pair|
|8.2.36|6.6|Administration audit, standard lifecycle,23 installation cases,9 automatic and10 bulk scenarios,26 self-release failures/absence plus successful active replacement/fresh bootstrap, full two-network/three-site administration/activation lifecycle|
|8.2.36|6.5|Native activation rejection; forced-active bootstrap stays inert and renders requirements|
|8.1.34|6.6 and6.5|Real unsupported-PHP/both standalone checks, native activation rejection and safe forced-active bootstrap|

The native worker uses normal core debug settings and excludes engine deprecations for old core on newer PHP; standalone plugin tests run with `E_ALL`. This does not certify upstream core as deprecation-free. Native update health requests are mocked; no browser, live GitHub release or real HTTP health evidence is added. These rows cover representative minimum/current endpoints, not every intermediate WordPress release or future PHP version. Broader Multisite updating/rollback, persistent caches, routers and crash/failover remain open release checks.

## Normal single-site installation audit

Use a new private output directory and the existing rootless harness:

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-normal-install-new-run \
  --normal-install-only --php 8.2 8.5
```

The container-only `tests/integration/native-normal-install.php` creates a fresh private WordPress database without loading the updater. It removes the known inactive source copy, then installs the newly built ZIP with native `Plugin_Upgrader` and direct filesystem access. Installation must succeed with no skin errors, leave the plugin inactive, expose the correct native headers and produce exactly the ZIP's complete file inventory and SHA256 hashes. Native activation must succeed; a separate process must load the installed coordinator/admin/update/guard hooks. Native deactivation must leave files, registry and automatic-update choices intact, and another process must remain inactive without loading updater classes or update/guard hooks. Activation must not persist a self-registration. No maintenance file may remain.

All four PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pairs passed on 2026-11-29. Each phase requires an explicit success marker, not merely exit status zero. HTTP and mail are disabled before bootstrap; private database readiness waits for TCP rather than MariaDB's temporary initialization socket. Container and network cleanup passed. This is native API/CLI evidence for a development ZIP, not an authenticated browser upload, alternate filesystem test or certification of the future v1.0.0 artifact. The local development installations are not used as mutation targets.

## Multisite ZIP installation audit

Run the container-only installation mode with a new output directory:

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-multisite-install-new-run \
  --multisite-install-only --php 8.2 8.5
```

The existing disposable Multisite fixture gains `--zip-install`, restricted to the private runtime container. It installs the built development ZIP through native `Plugin_Upgrader` in Network Admin and compares every installed file/hash with the archive. Installation must remain inactive with unchanged registry and automatic-update choices. Existing checks then exercise network-only activation enforcement, native promotion to network activation and explicit network activation. A fresh Network Admin process must load the installed hooks.

The added phase helper creates a nonempty shared registry through production `Registry`, records automatic-update choices and a managed plugin's active/automatic choices on both sites, then checks an independent second-site bootstrap and Network Admin management restrictions. Native network deactivation must preserve the complete installed ZIP tree, managed file, shared registry and all recorded choices. Independent Network Admin and second-site processes must remain inactive without updater hooks. Each worker requires an explicit completion marker; cleanup removes all28 owned tables and temporary files, followed by owned container/network cleanup.

All four PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pairs passed on 2026-12-13, using real private network tables, process-local actors and blocked HTTP/mail. No host database/configuration or mounted host files are used. This proves native API/CLI installation and activation lifecycle for a development ZIP; browser upload, actual browser sessions, alternate filesystems, the future final v1 artifact and successful Multisite updates/automatic/bulk/rollback remain separate release checks. Earlier two-network registry evidence remains separate from this one-network/two-site-per-pair installation audit.

## Existing-plugin registration audit

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-registration-new-run \
  --registration-only --php 8.2 8.5
```

The container-only `tests/integration/native-registration.php` exercises production admin `process_request` with native WordPress capabilities/nonces and real installed-plugin discovery. Active and inactive plugins register explicitly; missing Update URI fails by default and succeeds only with the per-submission pending checkbox. Pending records retain their missing-header diagnostic. Fifteen rejected submissions cover invalid nonce, method and actor, duplicate identity/repository, missing/disabled/mismatched/wrong-host headers, unsupported standalone files, shared entry-point directories, absent/wrong-case basenames, reserved self-registration and invalid checkbox input. Each rejection compares real SQL registry/active/automatic rows and all plugin file hashes before/after.

The actual non-autoloaded schema envelope is read directly from SQL. A separate process verifies the same saved envelope and records, native rendering and pending diagnostics. A nonce for a different removal target must fail without changing SQL. The test deliberately removes only its own orphan fixture file, verifies the registration remains, then explicitly removes all four records. Another process verifies the empty envelope and preserved remaining file hashes, activation and auto-update choices. Registration and removal attempt no remote HTTP. The fixture's initial activation/choice setup and deliberate orphan creation are distinct from registration effects.

Each runtime/core pair also reruns the existing real Multisite `--management` flow: two networks/three sites, native network handlers/nonces/303 redirects/notices, shared per-network SQL registry, independent network scope and nonce rejection, role/context denial, fresh reads and explicit removal. Its HTTP is mocked and it includes the existing install-preview/review regression; that does not complete the separate M8 GitHub-installation audit.

All four PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pairs passed on 2026-12-13. All38 owned Multisite tables per pair and disposable containers/networks were cleaned. This is native API/CLI evidence with process-local actors, not authenticated browser sessions. Host installations and their managed plugin choices are untouched. No shipped PHP changed.

## GitHub-based installation audit

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-github-install-new-run \
  --github-install-only --php 8.2 8.5
```

This mode runs the eight existing focused suites for release/package discovery, destination checks, registry coordination, review records/storage/service and installation administration with `E_ALL` on each selected PHP branch. For each WordPress core it then runs all native single-site installation scenarios and the real two-network/three-site Network Admin management/install flow. The report saves both the expected native scenario names, read from the fixture, and the observed explicit completion lines. Missing, duplicate or unexpected scenario results fail the audit even when the runner exits zero.

On 2026-12-13, all23 scenarios passed on each PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pair (92 native scenario executions). They cover confirmed success/admin rendering, strict automatic registration without activation, installed/empty/case/registered destination conflicts, malformed preview and confirmation packages, post-copy/partial-copy failures, registration or cache-clear failure, changed/tampered content, replay, fresh filesystem checks, exceptions and ownership-safe cleanup or conservative retention. Focused review tests additionally cover expiration, identity/destination changes, capabilities/nonces/context and cooldown enforcement.

The Network Admin flow independently proves protected inspection, a persisted network/user-scoped review, rejection of confirmation in another network without consuming the original review, fresh-request confirmation, exact installed bytes, automatic registration, consumed review, separate native Network Activate link and no activation or temporary-file leak. Its existing shared-registry and permissions checks also pass. All38 private tables per pair and the owned containers/network were cleaned; real development installations and their activation/update choices are untouched.

GitHub HTTP is mocked and package bytes are synthetic valid/invalid test fixtures; no new live public repository or authenticated browser execution is claimed. Earlier user-reported public inspection/review/install/registration/separate activation evidence remains separate, with its originally unspecified runtime/browser details. Native activation links and server rendering do not establish browser/accessibility conformance. The future final v1 artifact, alternate filesystems/caches and broader release gaps remain open. No shipped PHP changed for this audit.

## Manual and automatic update audit

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-updates-new-run \
  --updates-only --php 8.2 8.5
```

This mode runs focused manual-check, metadata, upgrade-guard, native-session/router and validated-handoff suites with `E_ALL`, followed by native manual/automatic/bulk scenarios on both cores. Every expected scenario must produce exactly one explicit result; names/counts are retained in the JSON report. All four PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pairs passed on 2026-12-13 (92 native scenario executions and12 focused runner executions).

The container-only `native-manual.php` fixture uses real `Plugin_Upgrader::upgrade()` for inactive and active success, injected post-install failure/rollback, and invalid-ZIP denial. It verifies native metadata composition, exact final bytes, unchanged active/auto choices (manual updates work with automatic updates disabled), expected failure diagnostics, maintenance/temporary/backup cleanup and lease release after native shutdown callbacks. No automatic health request is expected from this manual path.

The existing automatic fixture runs all nine cases: opt-out, globally disabled, VCS suppression, filter denial, inactive success, active success, mocked fatal health response, mocked loopback transport failure and post-install failure. Native eligibility must match core policy; denied cases must not download. Native filesystem rollback restores original bytes for failing active updates and reports the expected rollback status. The ten mixed-source bulk cases cover both provider orders, download/ZIP/install failures, surrounding unrelated items and unregistered GitHub coexistence, preserving per-item results and unrelated sources.

All three fixtures install option guards before bootstrap or fixture read overrides. Registry/activation/automatic option mutations fail the test; cron/email writes are discarded in the fixture. Canonical registry/activation/automatic/cron/email values are compared after removing read overrides. These protections preserve private source database state; they do not prove real cron scheduling or email aggregation. Downloads, metadata and automatic health responses are mocked; copy/backup/rollback/cleanup and advisory-lock coordination use native WordPress/direct filesystem/database APIs in owned temporary trees.

This audit covers native single-site API execution with synthetic packages, not authenticated browser updates, real active-plugin HTTP health, full scheduled cron execution, successful Multisite update/automatic/bulk/rollback, alternate caches/filesystems/DB routers or crash/failover. Earlier isolated public1.0.0→1.0.1 evidence remains separate. Host installations and their managed1.0.1/activation/auto choices are untouched. No new public version or shipped PHP change was needed. The subsequent failure audit extends the manual fixture from four to eight cases; `--updates-only` automatically includes the additional stale-offer cases, while the92-execution count above records the original update checkpoint.

## Malformed packages, API failures and registry conflicts

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-failures-new-run \
  --failures-only --php 8.2 8.5
```

This audit runs25 focused suites with `E_ALL` per PHP branch: API transport/resilience/composed response matrix, cache/backoff/release scanning, safe check states, archive paths/records/CRC/expanded-byte limits, packaged headers, staged files, asset redirects/size limits, replacement checks, registry storage/locking/discovery/URI/URL rules, installation destination/discovery/coordination and native handoff/router/session gates. These use deterministic HTTP/cache/database doubles and real local byte/tree fixtures; they do not contact GitHub.

Each PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pair additionally runs all eight native manual and23 native installation scenarios plus the three-phase persistent registration audit. The manual fixture first creates a healthy native offer, then changes only the mock API or registry view before upgrade. Timeout, rate limiting, inaccessible repository and unsupported schema must deny that stale offer with the exact expected error and zero package downloads. Active-state fixtures must retain original bytes and activation/automatic choices, and remote sentinel text must not appear in the native skin. A second native rate-limited upgrade must retain the same diagnostic without another API request or package download. Existing success, malformed-ZIP and post-copy rollback cases remain controls.

The registration audit checks15 rejected submissions per pair with SQL/file snapshots, fresh-process persistence and target-bound removal nonce, followed by explicit removal including a retained orphan. The installation scenarios verify destination conflicts, malformed preview/confirmation, tampering, replay and cleanup or explicitly conservative retention on uncertain failures. Expected scenario names/counts must match observed completion lines exactly.

All76 top-level results passed on 2026-12-13:50 focused runner executions,124 explicit native manual/install scenario executions and12 persistent registration phases across the four pairs. Pre-bootstrap option guards remain installed; registry/activation/automatic/cron/email state and owned resources are checked, and containers/networks are removed. These are native single-site APIs with mocked HTTP and process-local activation/cache views, not real network throttling, authenticated browser/active HTTP health, concurrent writers, alternate persistent caches/DB routers or successful Multisite replacement/rollback. No production PHP or actual installed plugin version/choice changed. Existing real Multisite registration evidence remains separate.

## Self-update release audit

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-self-update-new-run \
  --self-update-only --php 8.2 8.5
```

The harness builds a fresh development ZIP, derives its tag from the source header, and starts with an inactive parent installation to avoid loading duplicate source/installed classes. Five focused suites per PHP branch cover self identity/routing, packaged-plugin gates, validated handoff and native routing. Each core/runtime pair then verifies complete release inventory/hashes, archive/header/runtime gates, native extraction/staged files/fresh packaged bootstrap and the native self-metadata adapter.

The existing native self fixture runs all26 unavailable/invalid/empty-release scenarios, a fresh recovery offer, full active manual replacement from a synthetic0.0.9 baseline and a separate fresh process that loads the installed target and reports native `no_update`. The report requires every expected failure-profile name exactly once. The installed tree must exactly match the ZIP, including removal of an obsolete baseline file. An unrelated real SQL registration remains unchanged, with no persisted self record.

An added `automatic` fixture mode checks native `WP_Automatic_Updater`: opt-out must deny both eligibility and execution without a package download; eligible opt-in must perform full active self-replacement. The mocked health request requires maintenance mode, the original backup and physical/registry lock ownership. Native deferred backup callbacks must also retain ownership, then release locks and clean maintenance/temp/backup files. A fresh worker loads the replacement, proves the baseline marker/obsolete file are gone, and verifies unchanged unrelated registration and activation/auto choices. Option views and actors are process-local; canonical SQL/source snapshots remain unchanged through pre-bootstrap write guards.

All four PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5 pairs passed on 2026-12-13:104 failure/absence profile executions, four manual replacements, four automatic replacements and fresh target bootstrap after each. All32 top-level results passed, including10 focused runner executions; owned SQL options/trees/containers/network were cleaned. The target is a newly built development0.1.0ZIP, not a published v1 artifact or historical release. Metadata/download/health HTTP is mocked. Browser interaction, live public/historical baselines, automatic self-update failure/rollback, Multisite self replacement, persistent caches/DB routers and crash/failover remain release checks. No installed host plugin version or preference was changed, and no external version bump was needed.

## Security-sensitive path review

The 2026-12-13 trust-boundary review found and fixed SR-001: an encoded GitHub metadata response could expand in bundled Requests before the client's response-size check. A request-scoped pre-parse guard now rejects unsupported encoded bodies while retaining status/retry guidance; identity responses remain supported. Native parser negative controls and guarded16MiB subprocesses verify the fix on WordPress6.6/local7.1.5 and PHP8.2.36/8.5.13. This does not establish that a full WordPress site runs in16MiB.

See the source-repository [review report](tools/SECURITY-REVIEW.md) and [exact runtime hash inventory](tools/security-review.json) for reviewed boundaries, evidence and limits. These are developer artifacts excluded from release ZIPs. All46 standalone suites per branch and critical native install/manual/automatic/bulk/self-update paths passed after the change. The full runtime coding-standard audit remains0/0; its current catalog has70 line-local explanations (the original68 plus two exact native Requests hook-name exceptions). No security rule families were disabled.

The initial source inspection and source-hashed regression review are complete, but the remaining browser/live HTTP/cron/Multisite replacement/cache/router/crash/failover and final-release gaps above remain open. The release acceptance criteria are not certified by this review.

## User documentation and packaged guide

The README is the short product/setup entry point. [USER-GUIDE.md](USER-GUIDE.md) owns detailed registration/pending/orphan handling, installation/review/activation, metadata checks, native updates/self-updates, Multisite administration and troubleshooting/recovery. Architecture and Design retain component/design history; this document owns verification and developer tooling. The publisher packaging/publishing guide is now [PUBLISHING.md](PUBLISHING.md).

`USER-GUIDE.md` is a required public release input alongside the existing four Markdown files; the builder retains its tracked-input and complete runtime-inventory requirements. The runtime harness copies it into review inputs, and the native release check expects it. The normal-install audit now also validates the complete release/extraction/staged tree and fresh packaged bootstrap before installing.

The 2026-12-13 documentation checkpoint passed six packaging tests and all22 native audit results on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5. The58-file development ZIP includes the new guide and excludes planning/tests/tooling. README/User Guide links and anchors were checked against the repository; controls/copy/behavior were checked against the implemented admin and package paths. This does not add authenticated browser or accessibility evidence.

New required documentation must be tracked before the strict builder can use the working checkout, including `--allow-dirty`. Before that, verification can use an isolated `/tmp` source snapshot with its own staged index, without committing or modifying the working repository index. This checkpoint used `/tmp/10t-user-docs-review-source-20261213` and `/tmp/10t-user-docs-20261213-final`; the review artifact precedes the bookkeeping notes in this section and is not the final v1 release. Run Python packaging checks with `PYTHONDONTWRITEBYTECODE=1` to avoid regenerating tracked bytecode artifacts. Shipped PHP and the runtime security/standards hash inventories are unchanged.

## Compatible-release publishing documentation

[PUBLISHING.md](PUBLISHING.md) owns author-facing header/tag/asset/root rules, the generic curated ZIP example, current limits, GitHub publishing and post-publication verification. README links to it; the User Guide keeps administrator workflows separate. The updater-specific builder remains strict and is not presented as a universal plugin builder. The guide is now the sixth required public Markdown release input; it must be tracked before normal strict builds, and no release gate was relaxed.

Reproduce the executable documentation check with:

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-publishing-new-run \
  --publishing-only --php 8.2 8.5
```

The harness extracts the exact Python/header code blocks from the guide, creates a synthetic curated plugin, builds its ZIP and copies it into disposable containers. `native-publishing-example.php` composes production stable-release/unknown-main/package gates and verifies native exact-byte inactive installation, separate activation and cleanup. Each core also receives the updater's complete59-file development documentation ZIP and the normal package/bootstrap/install/activation/deactivation checks.

On 2026-12-13, all26 native audit results passed on PHP8.2.36/8.5.13 × WordPress6.6/local7.1.5, and all six packaging tests passed. Rerunning the exact example preserved the existing ZIP and failed with FileExistsError as documented. Guide/README/User Guide links and anchors resolve. The artifact's Python/header blocks match the final guide; surrounding prose received spacing polish after the snapshot, and this bookkeeping section follows it. Shipped PHP and runtime audit hashes are unchanged.

Evidence is `/tmp/10t-publishing-20261213-first`; its source is an isolated staged `/tmp/10t-publishing-review-source-20261213` snapshot, with no commits or working-index changes. The reviewed ZIP is development0.1.0, not the next v1.0.0 release. No tags, pushes, uploads, published releases or live post-publication checks were performed. [GitHub's official release instructions](https://docs.github.com/en/repositories/releasing-projects-on-github/managing-releases-in-a-repository) were checked for the documented web workflow; plugin compatibility policy comes from this repository's implementation. Remaining release gaps and the currently absent tracked license require review before actual publication.

## v1.0.0 candidate preparation

The bootstrap now identifies a v1.0.0 candidate; this is not a published or release-certified version. The version change is confined to metadata, and native test tags are derived from the actual packaged header rather than the earlier0.1.0 constant. Final candidate verification and unresolved gates are recorded in the source-repository `tools/release-readiness.json` and the private artifact's sidecar files.

Publication remains blocked while the owner license choice, clean reviewed release source and critical remaining workflow evidence are unresolved. In particular, authenticated browser/accessibility/negative interactions, real active-plugin HTTP health/full cron-email execution, successful Multisite replacement/automatic/bulk/rollback and self replacement, automatic self-update failure/rollback, public/historical self baselines, persistent caches/DB routers/concurrency/crash/failover remain outside the verified release scope. These require evidence or an explicit reviewed support-scope decision, not an inference from a successful ZIP build. No tag, push, upload or publication is authorized by candidate preparation.

The candidate uses the required `wordpress-github-updater.zip` filename and numeric1.0.0 header for local validation; candidate status belongs in the surrounding artifact/readiness notes, not an unsupported prerelease suffix. The managed test plugin's1.0.1 baseline and actual activation/automatic-update choices are preserved. Do not publish a review artifact built with `--allow-dirty` as though it came from clean tagged source.

## Contribution workflow

Use explicit requires, the `TenT\GitHubUpdater` namespace, WordPress-style filenames and readable components. Production must not require Composer. Keep changes scoped and run tests appropriate to the component; use the existing fixture environments for offline logic and mock HTTP failures. Integration harnesses require explicit disposable single-site roots and should run sequentially because registry locks intentionally coordinate participating processes.

When reporting verification, distinguish offline doubles, native APIs with mocked responses, public HTTP, server rendering and actual browser/runtime testing. Record limitations and partial/uncertain filesystem outcomes. Do not commit or push without the maintainer's instruction.

Local planning documents must remain untracked and excluded through `.git/info/exclude`, rather than committed `.gitignore` rules. Verify with `git ls-files -- ROADMAP.md AGENTS.md` (no output expected) and `git check-ignore ROADMAP.md AGENTS.md`. Do not include those local files or Git metadata in release ZIPs. Public documentation belongs in the four linked Markdown files; avoid duplicating changing status across them.

## WordPress coding standards

Development tooling is isolated under `tools/composer.json` and `tools/composer.lock`; production does not load Composer or vendor files. Install the development dependencies in a PHP environment with their required XML extensions, then run from the checkout root:

```sh
composer --working-dir=tools install
php tools/vendor/bin/phpcs --standard=.phpcs.xml.dist
php tools/vendor/bin/phpcs --standard=.phpcs.xml.dist --report=json --report-file=/tmp/10t-phpcs.json
```

The ruleset scans the bootstrap and all shipped PHP under `includes/` using the full `WordPress` standard, the plugin text domain and minimum WordPress6.6. Tests, packaging scripts and vendor files are outside this runtime audit. The lock pins WordPressCS3.4.1, PHP_CodeSniffer3.13.6, PHPCSExtra1.5.1, PHPCSUtils1.2.3 and the Composer installer1.2.1. Tool vendor/cache paths are ignored in Git; local planning exclusions remain in `.git/info/exclude`. The release builder excludes tooling/dependency files.

The initial full scan on PHP8.5.4 found **991 errors and244 warnings across53 runtime files**, with620 automatic-fix candidates and514 documentation findings. Remediation now passes the full ruleset with **zero errors and zero warnings**. `tools/phpcs-audit.json` records the current per-file hashes, original totals and70 documented line-local exceptions. It does not grandfather findings or disable rule families. A full security-sensitive-code review remains a separate release task.

Sensitive alerts were traced manually:

| Findings | Reviewed contract and remediation guidance |
| --- | --- |
| Three nonce alerts and six REQUEST_METHOD unslash/sanitization alerts | Admin transport passes raw POST to process_request, which checks context/capabilities, exact POST, scalar bounds/unslashing and scoped native nonces before actions. Do not sanitize malformed input into an accepted identity or method. Keep these checks and document narrowly scoped tool exceptions. |
| One escaped-output alert | Registry navigation assembles links using esc_url and esc_html__ before joining them. Preserve late escaping at each URL/label rather than escaping the completed anchor markup. |
| Two exception-escaping alerts | Registration restoration interpolates fixed internal field names into exceptions, not rendered user data. Preserve model errors as plain text and escape at the output boundary. |
| Nine prepared-query/direct-query/caching alerts | The three private lock-query helpers receive only wpdb::prepare results from their callers. GET_LOCK/RELEASE_LOCK/ownership queries require the live primary connection and must never be cached. Document these precise exceptions; keep prepared placeholders and ownership checks. |
| Direct filesystem and suppressed-warning alerts | Archive/staging readers require bounded streams and lstat semantics; private temporary paths require exact modes and owned cleanup. WP_Filesystem remains mandatory for native installation/replacement. Filterable wp_delete_file or whole-file reads are not interchangeable with these security checks. Review each site and retain narrow explanations. |
| set_error_handler alert | ZIP content checking uses a scoped warning handler restored in finally to suppress untrusted decompression diagnostics. It is production error handling, not debug logging. |

Remediation should separate reviewed formatting fixes, meaningful method/property documentation and local justified exceptions. Review every automated diff before applying it to security-sensitive loops, callbacks or file operations. Preserve public hook signatures, capability/nonce checks, SQL lock behavior, direct filesystem ownership and package limits; passing PHPCS alone does not prove runtime/security correctness.

For this review, Composer2.11.3 was fetched from the official distribution and SHA256 verified. The installed CLI lacked XML modules, so the matching Ubuntu php8.5-xml8.5.4 package was downloaded and extracted under `/tmp/10t-wpcs`; a temporary PHP wrapper loaded its modules only for Composer/PHPCS. No system packages/configuration or production dependencies changed. Composer validation passed with its undeclared-license warning; no license choice was invented. Targeted admin,271-denial authorization, registry-lock, cached-releases and validated-handoff regressions passed. That initial audit did not change runtime PHP. The subsequent remediation and native regression evidence are recorded below. Tooling follows the [official WordPressCS installation guidance](https://github.com/WordPress/WordPress-Coding-Standards#installation).

## Manual registry checks

Manual browser checks: register a test directory-based plugin using its actual public repository; try unchecked/checked pending registration, an invalid URL and conflicting header; refresh after submission; remove only its registration and verify the plugin remains installed/active as before. On a disposable Multisite installation, repeat from Network Admin and confirm site-admin/unauthorized attempts fail and a second site sees the same network registry. The user reported verifying the single-site registration controls; detailed browser/runtime attributes were not recorded. Native single-site integration verified menus, handlers, nonce checks, redirects, rendering, cross-request persistence and cleanup programmatically. The real Network Admin management and shared-registry checks described below also passed; authenticated browser repetitions remain open.

## Development checks

Run from the plugin directory:

```sh
php -l wordpress-github-updater.php
php -l includes/class-environment.php
php -l includes/class-plugin.php
php tests/foundation.php
php tests/registration.php
php tests/option-storage.php
php tests/installed-plugins.php
php tests/repository.php
php tests/update-uri.php
php tests/registry.php
php tests/registry-lock.php
php tests/registry-update-cache.php
php tests/admin.php
php tests/api-client.php
php tests/api-resilience.php
php tests/api-response-matrix.php
php tests/release-selection.php
php tests/archive-manifest.php
php tests/zip-inspector.php
php tests/zip-contents.php
php tests/packaged-plugin.php
php tests/replacement-check.php
php tests/upgrade-guard.php
php tests/validated-handoff.php
php tests/native-session.php
php tests/staged-files.php
php tests/asset-downloader.php
php tests/check-state.php
php tests/stable-releases.php
php tests/release-tag.php
php tests/version-comparison.php
php tests/release-asset.php
php tests/cached-releases.php
php tests/native-router.php
php tests/update-metadata.php
php tests/plugin-information.php
php tests/install-release-discovery.php
php tests/install-package-discovery.php
php tests/install-destination.php
php tests/install-review-record.php
php tests/install-review-storage.php
php tests/install-review-service.php
php tests/install-registry-coordination.php
php tests/unsupported-environment.php wordpress
git diff --check
```

The offline API matrix runs real components together with deterministic HTTP, transient, clock and database doubles. It sends no network requests and does not boot WordPress:

| Boundary | Coverage |
| --- | --- |
| HTTP transport and response parsing | `api-client.php`, `api-resilience.php`: fixed endpoints, request bounds, JSON/media/root/size errors, status and retry-hint handling |
| Complete release retrieval | `stable-releases.php`: flags, dates, IDs, short pages, duplicates, ordering and scan limit |
| Cache and coordination | `cached-releases.php`: success/error lifetimes, bypass/invalidation, cooldown preservation, corruption, lock failures and scope isolation |
| Downstream metadata gates | `release-tag.php`, `version-comparison.php`, `release-asset.php`, `update-uri.php`: version/header/ZIP identity validation |
| Safe presentation | `check-state.php`: known/unknown errors, fixed guidance, retry hints and explicit healthy outcomes |
| Cross-component regressions | `api-response-matrix.php`: 44 staged failures through retrieval/cache/presentation, identity and pagination failures, warm-cache downstream rejection, forced-refresh failure and recovery |

The response matrix invokes downstream validators directly; `release-selection.php` separately exercises the production selector and composed checker through real retrieval/cache logic with offline doubles. Neither test establishes ZIP safety or installability.

The foundation checks use WordPress function doubles and separate PHP processes to exercise loading, activation guards and notices. They do not establish real WordPress activation or old-PHP runtime compatibility. Use WordPress Coding Standards when development tooling is available; no standards runner is bundled yet.

The unsupported-environment checks fail on PHP warnings and verify early return, activation rejection, escaped diagnostics and permission checks in both admin contexts. The `wordpress` scenario injects WordPress 6.5.9. Run `tests/unsupported-environment.php php` and `tests/unsupported-environment.php both` with a real PHP interpreter below 8.2 to exercise the PHP gate; these scenarios refuse to run on supported PHP. For example:

```sh
php8.1 tests/unsupported-environment.php php
php8.1 tests/unsupported-environment.php both
```

These isolated checks do not boot an older WordPress installation. Never downgrade the active site's PHP or WordPress files to perform compatibility checks.

In disposable WordPress environments, verify:

1. On WordPress 6.6 with PHP 8.2 and on current supported versions, confirm the Plugins screen recognizes the name, version and requirements; activate and reload the administration and front end without errors.
2. On an unsupported WordPress/PHP version, confirm native activation rejection. For an already-active plugin after an environment downgrade, confirm a useful diagnostic for authorized administrators and no coordinator loading or fatal error.
3. On Multisite, confirm network-only activation, successful Network Admin activation, and rejection of programmatic site-only activation. An incorrectly site-active copy must not initialize the coordinator.
4. Confirm registry page rendering/registration do not themselves fetch GitHub or perform updates, and that plugin initialization and a read-only page view do not create registry records. Test admin registration/removal separately with fixture cleanup.

Offline logic tests cover repository normalization, versions, releases, registry validation and package identity with mocked HTTP. Installation, replacement, rollback and self-updates require disposable single-site and Multisite integration environments. Never test destructive update behavior on production.

## Native automatic-update verification

The integration harness runs against an explicitly supplied disposable **single-site** WordPress installation with a standard `wp-config.php`:

```sh
php tests/integration/native-automatic.php /absolute/path/to/disposable-wordpress all
```

It uses that installation's native core and database connection for read-only preference snapshots and advisory locks. Random temporary plugin/content directories and a shadow core confine replacements and maintenance files. Registry, activation and auto-update choices are process-local read fixtures; native update/scrape transients use memory and all HTTP is mocked. No real managed plugin is updated. Individual scenarios can replace `all`: `optout`, `disabled`, `vcs`, `filter-deny`, `inactive`, `active-success`, `active-fatal`, `loopback-error`, `install-failure`.

All nine scenarios passed on WordPress 7.1.5 / PHP 8.5.4. Native opt-out/global disabling/VCS protection/policy denial prevented package downloads. Opted-in inactive and active updates installed exact fixture bytes. Active health checks ran core's real scrape-response parsing with mocked healthy/fatal/transport responses; fatal and loopback failures restored old bytes and reported core's rollback result. Post-install failure restored the old files through core's deferred backup handling. Maintenance mode, ZIP/staging/backup files and both advisory locks cleaned up, while activation/automatic-update choices and actual site options stayed unchanged. Both scopes remained owned at the native health check and after the automatic operation until shutdown.

This covers `WP_Automatic_Updater::should_update()` and `update()` using generated native offers. It does not execute fixture plugin PHP, create a real fatal page, test browser toggle persistence, make real health-check loopbacks or run cron scheduling/email aggregation through `run()`. Real Multisite, minimum-version runtimes, non-direct filesystems and connection-loss/crash recovery remain outside this evidence. Eligibility and core health-check behavior were reviewed against [WordPress 6.6 automatic updater source](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/class-wp-automatic-updater.php).

## Mixed-source native bulk verification

```sh
php tests/integration/native-bulk.php /absolute/path/to/disposable-wordpress all
```

This opt-in single-site harness uses the same temporary content/shadow-core isolation, standard-config requirement, native database connection and process-local preferences/transients as the automatic harness. All HTTP is mocked; actual installed plugins and site registry/activation choices stay unchanged. Ten scenarios cover managed-first/unrelated-first batches, managed download/invalid-ZIP/post-install failures, unrelated download/post-install failures, an unrelated update between two managed updates, another updater using `update_plugins_github.com`, and an unrelated-only batch.

All ten passed on WordPress 7.1.5 / PHP 8.5.4. Native `wp_update_plugins()` composed offers and `Plugin_Upgrader::bulk_upgrade()` preserved per-basename results and batch order. Exact download order/source and resulting files matched expectations, including restoration of failed installs without corrupting successful items. Unregistered plugins kept their normal native download path, including responses supplied by another updater sharing the GitHub hostname hook. Cooperative scopes stayed owned through the managed batch; native shutdown restoration/backup deletion and staging/temp/maintenance/lock cleanup passed. Browser bulk UI, Multisite, minimum versions, custom filesystems and uncooperative writers remain separate release coverage. No production code changes were needed.

## Release packaging

Release ZIPs must contain the `wordpress-github-updater/` root directory and runtime files. Omit Git metadata, development tests and local planning documents (`ROADMAP.md` and `AGENTS.md`). Those planning documents are locally excluded from Git and must never be committed. Use the development-only builder and native verification steps below.

Build from a reviewed, clean checkout using Python3 and Git (POSIX development environment). The builder reads tracked runtime PHP and the four public Markdown documents, plus a tracked LICENSE file if present. It rejects tracked local planning files, untracked/missing runtime PHP, symlinks/hardlinks, an output inside the checkout, an incorrect asset filename and overwriting an existing artifact. The ZIP uses sorted paths, fixed timestamps/permissions and stored entries for reproducible bytes without compressor-version variability. It does not change source versions or choose a GitHub release tag.

```sh
mkdir -p /tmp/10t-release
python3 tools/build-release.py --output /tmp/10t-release/wordpress-github-updater.zip
php tests/integration/native-release-package.php /absolute/path/to/wordpress /tmp/10t-release/wordpress-github-updater.zip v0.1.0
PYTHONDONTWRITEBYTECODE=1 python3 tests/release-packaging.py
```

Use the intended stable release tag matching the packaged Version in the verification command. The current source version is0.1.0; the example is a local packaging check, not a request to publish that version. The native verifier requires a standard single-site WordPress install and reads original registry/activation/auto-update SQL snapshots. It protects a private ZIP copy, applies production record/manifest/CRC/header/tag/runtime validation, compares every file SHA256 with the complete checkout inventory, extracts only into a private temp tree using native direct filesystem APIs, checks staged bytes, and starts a separate native WordPress process using only the packaged plugin. All verification HTTP is denied. It requires the packaged coordinator and admin/update/guard hooks to load, then removes the private extraction. It does not replace the installed updater or prove a self-update/rollback.

A dirty checkout fails by default. For local review only, pass `--allow-dirty`; the JSON result records dirty_source=true. Never present that artifact as a clean tagged release. Builds use working-tree bytes: do not edit inputs during a release build, and verify the artifact against the same checkout. Build twice into separate output directories to compare SHA256. The JSON output includes filename, file count, size and digest. Python/Git and verification tooling are development-only; the plugin does not acquire production dependencies.

After packaging and self-update acceptance are complete, upload the exact `wordpress-github-updater.zip` as a release asset on the configured updater repository; GitHub-generated source archives are unsupported. Do not include tests, tools, Git metadata, caches or local planning files. Publishing, pushing and version bumps remain explicit maintainer actions.

## Component verification notes

These notes describe scoped checks, including historical incremental checks. Later automatic/bulk evidence above extends earlier manual-only coverage; real Multisite/minimum-runtime/browser coverage is not implied.

### HTTP failures, timeouts and rate limits

All failure scenarios are tested with mocked responses; tests do not deliberately exhaust GitHub limits or require a new managed-plugin version. Safe error-state presentation and native metadata composition have separate component regressions.

### ZIP record inspection

`php tests/zip-inspector.php` uses actual temporary ZIP bytes, independently written Python ZIP vectors, hostile record mutations, truncation at every byte of a small archive, descriptors, overlap checks, path/type/extra-field failures and an oversized sparse file. Fixture creation uses test-only zlib; Python is not needed to run the embedded vectors. Temporary files are cleaned up. No archive is extracted.

### ZIP payload integrity

`php tests/zip-contents.php` covers real ZIP payload corruption, CRC and size mismatches, truncated/extra/concatenated deflate data, stored/deflated and descriptor cases, empty files/directories, an actual file-size overflow, exact size boundaries, deadlines, missing-zlib behavior and stream/error-handler cleanup. A subprocess validates 100 MiB of expanded content with PHP `memory_limit=16M`. No archive is extracted. The optional `plugin_prefixes()` API retains only the first 8 KiB of up to 64 top-level PHP files and returns them only after every payload passes; ordinary `check()` still returns only an integrity result. `Packaged_Plugin` consumes these prefixes. The read-only `Replacement_Check` preflight adds destination/activation-requirement checks; coordinated native upgrades enforce these gates before replacement; the downloader callback retains cleanup ownership throughout validation.

### Scoped validated handoff (not native approval)

`php tests/validated-handoff.php` covers fresh selection, real ZIP/preflight checks with HTTP/DB doubles, nested mutation denial, tampering/installed changes, expired callbacks, legacy single-lock behavior, connection ownership loss, strict candidate identity and cleanup on return/error/exception. Simulated network scopes share the physical lock; this is not real Multisite coverage. Native DB verification used a synthetic package and mocked HTTP, confirmed independent-connection contention for both scopes and checked temporary/cache cleanup plus unchanged plugin/options.

### Staged-file verification

`php tests/staged-files.php` uses disposable real trees for exact binary/empty/multi-chunk contents, changed/missing/extra/case/type/link/permission failures, explicit/implicit directories, invalid ZIP inputs, expanded-node bounds and timeout checks. Native verification extracted a synthetic ZIP with WordPress `unzip_file()` into `/tmp`, matched its payload hashes, rejected subsequent tampering and cleaned up. No installed plugin was extracted over or replaced. Native extraction behavior was reviewed against [WordPress 6.6 file APIs](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/file.php).

### Explicit native update sessions

`php tests/native-session.php` uses native-method doubles and real temporary trees to test protocol binding, installed/tampered data, destination changes, failure/exception restoration, retained backups on restoration failure, cleanup failure and lost ownership. A separate installed-WordPress check executed actual native replacement and failure rollback only in an isolated `/tmp` plugin/content tree, using synthetic HTTP and process-local registry/activation read fixtures. No real managed plugin was replaced, and the separate public test repository subsequently published v1.0.1; public upgrading evidence is recorded below. Hook order and native backup APIs were reviewed against [WordPress 6.6 WP_Upgrader](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/class-wp-upgrader.php) and [Plugin_Upgrader](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/class-plugin-upgrader.php).

### Native update metadata and standard routes

Run `php tests/update-metadata.php`, `php tests/native-router.php` and foundation/selection/handoff/session regressions after integration changes. Installed-core checks composed a real `wp_update_plugins()` offer, preserved an unrelated source, then upgraded a disposable fixture through manual and opted-in inactive automatic native APIs using synthetic HTTP. Actual site registry/activation/auto-update options remained unchanged. A subsequent native check seeded the actual public v1.0.0 release in an isolated copy, then installed the actual public v1.0.1 through the generated offer and production gates. Every installed file SHA256 matched the downloaded ZIP, native follow-up reported no newer release, and backup/temp cleanup and activation/auto-update choice preservation passed. GitHub HTTP was live; only the unrelated WordPress.org update response was mocked. The actual test installation was already1.0.1 and was left unchanged. Browser interactions, real HTTP active-plugin health checks, Multisite and minimum-version runtimes remain unverified; mocked-loopback automatic and mixed-source native bulk scenarios passed as described above. CLI filesystem selection on the actual installation returned FTP; replacement currently requires direct filesystem access, and web runtime selection remains unverified.

### Native version details

`php tests/plugin-information.php` covers identity, escaped rendering, current/selected versions, cached retrieval, failed-check fallback prevention, deregistration and unrelated lookup preservation without downloads or option writes. Foundation checks cover administration-only registration. An isolated installed-core check used real public v1.0.0/v1.0.1 metadata and native `wp_plugin_update_row()`, `plugins_api()` and the full `install_plugin_information()` renderer. The row contained the correct version and update link; the modal rendered the GitHub releases link without a new-install action. Fixture cleanup and unchanged actual registry/activation/auto-update options passed. This verifies native server-rendered HTML, not browser interaction. Contract source: [WordPress 6.6 plugin information API](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/plugin-install.php).

## Public test repository provenance

The user supplied [wordpress-schedule-post-updates](https://github.com/brock10t/wordpress-schedule-post-updates) as a public test plugin. An initial read-only native WordPress HTTP check observed `v1.0.0` and an uploaded `wordpress-schedule-post-updates.zip` on 2026-11-22. Later package-stage checks downloaded this baseline temporarily and verified ZIP structure, expanded sizes and CRCs without extraction or installation; a later packaged-header check also passed identity, release-version, repository and declared PHP/WordPress requirement gates on the current native runtime. Those early checks did not extract or install. Later public upgrading is documented in the native metadata verification notes above. This repository is unrelated to the updater's still-unconfigured built-in self-update source. Automated transport tests use mocked responses and do not depend on this live release remaining unchanged.

### New-install package discovery

`php tests/install-package-discovery.php` tests real stored/deflated ZIPs, arbitrary visible main names, missing/ambiguous/hidden entry points, non-main CRC corruption, wrong/unsafe paths/types/collisions,64-prefix/8KiB bounds and existing identity/runtime gates. The full standalone suite plus native mixed-source and active-fatal rollback regressions passed after sharing internals. A read-only native public v1.0.1 download discovered the exact test-plugin basename, passed runtime checks and cleaned its temp without changing installed code/preferences. Minimum runtimes and real Multisite remain unverified; no new-plugin installation acceptance follows from discovery alone.

### New-install destination preflight

`php tests/install-destination.php` covers real temporary filesystem conflicts/limits and registry/network-storage doubles. The full standalone suite passes. Native read-only inspection verified actual registry rejection and fail-closed root writability: the CLI user cannot write the real plugins root, even with a process-local direct filesystem instance. No permissions/configuration were changed; successful web-runtime installation and real Multisite remain unverified.

### Initial asset metadata check

A native metadata-only check identified the existing test release's `wordpress-schedule-post-updates.zip` (declared 10,987 bytes) using an explicit in-memory test registration. It did not infer or register an installed main-file basename, download the archive, or validate its contents. That was an early metadata-only check; the public repository and actual local test installation subsequently reached v1.0.1, and isolated public upgrading is verified above. No local downgrade is required.


### Installation review identity model

`php tests/install-review-record.php` composes real ZIP package/release discovery with actor/session/network/clock doubles. It covers plain schema roundtrip, field-order canonicalization, missing/extra/unsupported fields, typed and nested identity corruption, exact asset endpoint/registration/byte/release/basename comparison, distinct issued tokens, absence of raw tokens/sessions/paths in plain data, exclusive15minute expiry, future timestamps, anonymous/missing session rejection and cross-actor/session/site/network isolation. Network scope across blogs is doubled, not real Multisite. Shared real-ZIP fixture definitions live in `tests/support/install-package-environment.php`; test runners remain independent. The full standalone suite passed PHP8.5.4 before final canonical-map handling, which passed targeted review tests afterward. No native authenticated HTTP session, storage write, replay consumption or install action is tested or implemented at this model checkpoint.


### Installation review storage

`php tests/install-review-storage.php` uses real release/ZIP identity inputs with option/cache/DB/actor/clock doubles. Covers fresh issue, replacement invalidating the old token, restored token removal, wrong-token/session/user/scope rejection, verified single consumption/replay absence, lazy expiry, expiry during deletion, non-autoloaded writes, malformed/scalar/unsupported state preservation, write/delete failure, busy/nested locks, ownership loss and release failure withholding an already-consumed review. Network storage is doubled, not native Multisite.

The full standalone suite passed PHP8.5.4 before the final post-operation expiry check; its targeted race/expiry test passed afterward. A separate native single-site process fixture issued a real non-autoloaded option with a synthetic validated ZIP identity, then raced two independent PHP consumers under actual advisory locks. Exactly one returned a record, the contender failed busy/missing, and a later replay found no review. Fixture option/token file/ZIP were removed and actual registry/activation/auto choices were unchanged. Actor/session parsing used process-local current-user/cookie fixtures, not authenticated browser requests or a newly created real login session. Native concurrency ran before the additional final expiry check; the delayed-expiry condition was exercised offline. No real Multisite/persistent-cache/failover or installation authorization evidence is claimed.


### Composed installation review service

`php tests/install-review-service.php` runs production cache/reader/selector/downloader/ZIP/package/preflight/review storage with deterministic HTTP/database/options/admin/nonce/session/clock doubles and real temporary ZIPs. Covers authorization before HTTP/writes, token-bound nonce, preview issue and path-free confirmation, forced scan/download, replay/session rejection before HTTP, changed release rejected before asset download, same-sized valid ZIP republishing detected by actual hash, new destination collision, capability loss during work, expiry during metadata retrieval, server cooldown honored after consumption, doubled network context/capability routing, no installation/registration output and all temporary-file cleanup. Shared handoff fixtures add optional HTTP observers/capability overrides without changing other tests' defaults. Full standalone suite and lint/diff checks passed PHP8.5.4; no native authenticated HTTP/nonce/browser, real Multisite/minimum-version or installation evidence added by this unhooked service checkpoint.


### Registry installation coordination

`php tests/install-registry-coordination.php` uses temporary files and DB/options/native-discovery doubles. Covers a real typed physical lease plus registry lease, strict completion without nested reacquisition, current version/Update URI/capabilities, one-attempt and expired callbacks, rejection before consumer entry for installed identities, no completion, caller verification failure, lost ownership, consumer exceptions, persistence failure vs corrupt readback, saved-state classification and post-save errors without erasing a potentially valid registration. The copy is simulated by the fixture; there is no native installation or safe-cleanup proof here. Shared replacement fixtures add an optional write-fault observer with unchanged defaults. The full standalone suite, changed PHP lint and diff checks passed PHP8.5.4. No native registry install roundtrip, minimum-version or real Multisite execution was added at this coordination-only checkpoint.


## Native confirmed-install verification

```sh
php tests/integration/native-install.php /absolute/path/to/disposable-wordpress all
```

Requires a disposable single-site installation with standard config/admin identity. Twenty-three native scenarios: cache-clear-failure, duplicate-installed, duplicate-empty, duplicate-case, duplicate-registered, malformed-preview, malformed-confirm, admin, success, post-failure, tamper, registration-failure, uncertain-registration, foreign-target, ownership-loss, post-tamper, replaced-target, bad-options, wrong-token, replay, partial-copy, fresh-filesystem, http-exception. All passed on WordPress7.1.5/PHP8.5.4. Metadata/package/loopback HTTP is mocked; actual core copying, real advisory locks, token-bound native nonce functions and review-option persistence run. Actor/session uses a process-local current-user/cookie fixture, not authenticated browser login.

Random private content/plugin/temp plus shadow core isolate replacements and cleanup. Registry read/write filters redirect to a distinct real non-autoloaded fixture option and return the unchanged value to avoid writing the actual registry. Cold-cache readback verifies persisted fixture registrations; fixture review/registry options and files are removed. Existing review state aborts before use; cleanup only targets owned fixture state. Actual registry/activation/auto-update options stay unchanged. The real managed test plugin is never removed/downgraded/updated by this harness.

Success copies exact fixture bytes, registers the expected basename and stays inactive. Post-copy or registration failures remove only a complete matching owned target; partial-copy, changed bytes/replaced inode, lost ownership and uncertain registration retain targets. Bad source staging/options/tokens fail before unsafe copying; replay is rejected; filesystem initialization does not depend on preview globals. Unexpected retrieval exceptions return fixed errors. No ZIP/stage leaks on tested paths. Source safety is cooperative, not protection against arbitrary privileged PHP.

The standalone suite and extended Staged_Files tests passed, including separate installed-subtree verification without weakening working-root exclusions. Focused existing native bulk-sandwich and active-fatal rollback regressions also passed. Minimum runtimes, real Multisite, real public new-plugin installation, browser interactions, actual authenticated HTTP actions, crashes/failover and automatic activation are not established. The new-install UI is now wired; native administration coverage is described below.


## Installation administration verification

`php tests/install-page.php` exercises native-menu/load-hook registration, scalar/length/POST/context/capability/nonces, full protected preview composition, escaped hostile plugin headers, ignored posted identities, token-only-in-POST/hash-only-storage, expired views, fixed303 redirects, safe one-time notices, scoped network forms and optional basename-bound native activation links. HTTP, database, identity and network context are doubled. Preview service fixtures now live in tests/support/review-service-environment.php; both runners remain independent.

`php tests/integration/native-install.php /absolute/path/to/disposable-wordpress admin` uses the submenu load/render lifecycle and actual install POST handler with native copying, nonce functions, review persistence and fixture database registration. It checks the fixed303 redirect, a fresh redirected-page instance's one-time success notice, separate native activation link, unchanged inactive/automatic choices and clean temporaries. Redirect is trapped after completion; actor/cookie is process-local, HTTP mocked and menus/screens are not exercised by an authenticated browser. This is native API/rendering evidence, not actual HTTP login, real public new-install, real Multisite or activation execution evidence.

All41 standalone runners passed PHP8.5.4 (unsupported-environment wordpress only). The16-case native install matrix passed WordPress7.1.5/PHP8.5.4; the final submenu lifecycle extension passed the admin scenario afterward. Existing actual plugin/registry/activation/automatic-update preferences remain unchanged. Minimum runtimes and old-PHP unsupported scenarios were not rerun.


Fresh-inspection regression: install-review-service covers absent filesystem singleton, direct initialization, FTP rejection without connecting, initialization failure without issuing a review, and reinspection after a cached empty release scan. Install-page asserts fixed actionable no-release/filesystem/root messages without remote text. Native admin fixture clears the filesystem singleton before preview to model an actual fresh request. These checks address a browser-reported generic inspection failure; they do not constitute a real authenticated browser test.


## User-reported public installation and activation

The user reports successfully installing `https://github.com/brock10t/wordpress-schedule-post-updates` through the repository URL flow in `/var/www/wordpress.develop`, accepting the review, observing automatic registration, and explicitly activating from the post-install screen. This is manual browser/live-public positive-flow evidence, beyond the earlier isolated fixtures. Browser, PHP/WordPress and installed release versions, network mode, filesystem settings and deployment of the preceding inspection correction were not reported. Do not infer those details or transfer settings from the separate autoupdate.develop installation. The final negative acceptance audit below closes the scoped M5 criteria; broader runtime/Multisite/browser/accessibility checks stay open.


## Final new-install negative acceptance

The22-case native matrix passes on WordPress7.1.5/PHP8.5.4. Four new duplicate previews cover an installed plugin, an empty directory, a case alias containing a foreign file and an orphaned exact registration. The actual admin inspection method returns the expected diagnostic, never extracts or issues review state, preserves all existing bytes/records and performs no registration writes. Actual review-option absence and real fixture registry readback are checked, alongside temporary cleanup and preference preservation.

Malformed-preview supplies a real ZIP with agreeing local/central CRC declarations that disagree with the actual payload; it fails full content checking before extraction or review issuance. Malformed-confirm first obtains a valid review, then receives identically sized corrupt ZIP bytes under unchanged asset metadata. It fails with the exact content CRC error after the second asset request, consumes the review and leaves no extracted target or registration. These composition checks complement the broader malicious ZIP/path/type/entry-point/runtime tests in install-package-discovery, archive-manifest, zip-inspector and zip-contents.

Every native failed-install scenario now asserts cold-cache fixture registry contents and the exact number of attempted registry writes. All ordinary pre-registration failures make zero attempts; failed registration makes one unsuccessful attempt and leaves the original empty registry. Deliberately corrupt readback remains unreadable and is retained with the destination, without treating it as a valid registration. Separately, install-registry-coordination proves an error after an actual valid save preserves that registration. Error does not mean rollback.

The full41 standalone suite passes (unsupported-environment wordpress only). Together with user-reported public browser installation, review, registration and explicit activation, this completes M5's recorded acceptance scope. HTTP and actor/session remain doubled in native negative cases; real Multisite, minimum runtimes, browser negative/accessibility interactions and crash/failover recovery are not certified. The user's additional installation is untouched by these tests. No production behavior changed in this acceptance checkpoint.


## M6 registry management interface

`php tests/admin.php` now checks installed versus orphaned records, retained orphan removal, fixed context/capability-gated native workflow links, escaped disabled-choice reasons, updater/exact-record exclusion, shared/case-aliased directories, orphaned directory reservations and the disabled no-eligible state. It also retains existing POST/nonces/context, explicit pending consent and mutation checks. The pending-default assertion targets the checkbox itself rather than unrelated prose. Single-site and Network Admin use doubles here, not real Multisite.

```sh
php tests/integration/native-registry-management.php /absolute/path/to/disposable-wordpress
```

This opt-in single-site fixture boots a temporary shadow core/content/plugin tree and selects an existing administrator only in process. Registry reads use a process-local valid envelope; any registry update or HTTP request throws. Real WordPress discovery, raw headers, escaping, links, nonce fields and submit-button disabled attributes are exercised. An installed record and orphan are shown; conflict/standalone choices are disabled, a separate plugin stays eligible, and a second snapshot with only a standalone plugin disables registration without blocking removal. Fixture source hashes and actual registry/activation/automatic-update snapshots are checked; no options, users, capabilities, installed production code or GitHub state are changed. Temporary files are removed.

Passed WordPress7.1.5/PHP8.5.4. Changed PHP lint, admin/registry/registry-lock/foundation/install-page/installed-plugins checks and diff checks pass. No real Multisite, authenticated browser/accessibility or minimum-runtime execution was added. WordPress6.6 Plugins capability and submit helper source were reviewed; source review is not runtime proof. Metadata/status retrieval and manual update-check controls remain the next M6 tasks; rendering itself stays free of HTTP.


## M6 cache-only update information

The management page now displays current repository/version/header state plus a cache-only update column. Run `php tests/cached-releases.php`, `php tests/stable-releases.php`, `php tests/release-selection.php`, `php tests/api-response-matrix.php`, `php tests/check-state.php` and `php tests/admin.php` for changes. Cache tests cover cold/warm/corrupt/expired reads and separate cooldown markers with no additional HTTP, lock queries or cache writes. Release composition covers changed installed versions/headers, missing cache versus completed empty data and downstream asset failures. Admin checks cover cold/newer/no-newer/empty/corrupt/cooldown/ordinary transport errors and local-version precedence, escaped text, no raw remote error or package URL, no registration writes, and single/network context doubles.

The native registry-management fixture additionally seeds only process-local site-transient cache: newer metadata, completed empty scan, separate cooldown and expired metadata. Actual WordPress rendering shows the expected safe states while the HTTP/registry-write guards remain active. Source hashes, actual registry/activation/automatic-choice snapshots and owned temporary cleanup remain checked. No GitHub requests, installed code changes or real network cache/Multisite proof are added.

All41 standalone runners passed PHP8.5.4 (unsupported-environment wordpress only); final ordinary-error/downstream-asset extensions passed targeted admin/selection checks afterward. The native fixture passed WordPress7.1.5/PHP8.5.4. Minimum runtimes, real Multisite and browser/accessibility coverage remain open. Peek is not a manual refresh; a cached newer candidate is not an approved archive or new update offer. The manual-check handler and native update-cache refresh are the next task.


## M6 explicit manual-check verification

`php tests/manual-check.php` composes production force/cache/selection with registry, HTTP, native-cache and capability doubles. It checks warm-cache bypass for exactly one repository, no asset requests/registry writes, server cooldown preservation, native whole-update-cache invalidation on success and failure, denied/missing registrations without invalidation, local header failure without HTTP, failed invalidation, installed/registry changes and newly conflicting registrations, lost capability and retrieval exceptions with cleanup. Network authorization is doubled.

Admin checks verify authenticated check routes, exact-basename nonce/forms, POST/type rejection, one-time notices and login-session/network key isolation. Existing registration/removal checks remain. Native verification:

```sh
php tests/integration/native-registry-management.php /absolute/path/to/disposable-wordpress check
```

The check mode adds the actual handler/native nonce, selected-repository metadata force (three mocked requests), fixed303 redirect, one-time success notice, native update_plugins invalidation, then cooldown refusal without further HTTP and a safe failure notice. It leaves the HTTP denial guard active for rendering. All caches/registry fixtures are process-local in a shadow tree; actual registry/activation/automatic preferences and source hashes stay unchanged. No actual browser authentication, live GitHub throttling or real Multisite/cache backend is established, and this fixture verifies invalidation rather than a subsequent core rebuild in another HTTP request.

All42 standalone runners passed PHP8.5.4 (unsupported-environment wordpress only); final fresh-readiness-conflict/session-isolation extensions passed targeted manual/admin checks afterward. Native check mode passed WordPress7.1.5/PHP8.5.4. WordPress6.6 invalidation source was reviewed, not executed. Minimum runtimes, real Multisite, broader permission audit and browser/accessibility checks remain open. No version bump is needed.


## M6 administration authorization audit

`php tests/admin-authorization.php` runs271 denied requests over register/remove/check/inspect/install in single-site and doubled Network Admin contexts. It covers each required missing capability, denied/wrong admin context, GET/HEAD/PUT/DELETE, missing/empty/legacy/wrong-scope/invalid/array/scalar/oversized nonce, malformed/missing/oversized target, cross-site/network action reuse, wrong removal/check basename or confirmation token, and malformed pending/URL fields. Denials must return errors before HTTP, option/source/native-cache mutation or advisory-lock queries. HTTP attempts throw, and state/query snapshots must remain equal. Unauthorized rendering and absent unauthenticated handlers are also checked. Shared fixtures moved to tests/support/admin-environment.php so the audit does not run another test runner.

```sh
php tests/integration/native-registry-management.php /absolute/path/to/disposable-wordpress audit
```

The audit mode adds50 rejected requests through real page processors/native nonce and capability functions: method, empty/expired/legacy/wrong-site nonce, target substitution, denied map_meta_cap, anonymous actor and changed parsed login-session token. Expired fixtures use native hashes for an old nonce tick; no waiting or production nonce lifespan changes. It first verifies a valid current nonce for each purpose. HTTP denial counters and native-cache snapshots remain unchanged, and the usual source/registry/preference guards remain. User/session selection is process-local, not a real login or authenticated browser request; fake cookie parser input is not proof of authentication. Real Multisite/network switching and role/browser workflows remain separate.

All43 standalone runners passed PHP8.5.4 (unsupported-environment wordpress only); final pending-null/false and native-expiry extensions passed targeted admin/audit checks afterward. All22 native installation scenarios and native manual-check mode pass with scoped actions on WordPress7.1.5/PHP8.5.4. Changed PHP lint and diff/documentation checks are recorded in the local roadmap. Old open forms are intentionally invalid after the action change; refresh/reinspect rather than accepting legacy nonces. No review-schema migration, option/user/role mutation, production installation change or version bump was needed. Minimum versions, old-PHP reruns, authenticated browser rejection and real Multisite remain unverified.


## M6 standard single-site behavior

`php tests/registry-update-cache.php` checks registration and removal invalidate only the native offer transient under Registry_Lock after a successful save; unrelated repository metadata survives. It verifies saved registration/removal remain saved after invalidation failure, failed storage/unauthorized attempts do not invalidate, and no lease remains. Site/network storage is doubled, not real Multisite.

```sh
php tests/integration/native-standard-behavior.php /absolute/path/to/disposable-wordpress
```

The fixture boots an owned shadow core/content/plugins/language/temp tree, loads the actual Plugin coordinator and chooses an existing administrator in process. Registration, active_plugins and auto_update_plugins writes are redirected to distinct real non-autoloaded fixture options with cold-cache readback; unchanged canonical return values prevent actual option writes. A global option-update guard rejects unrelated persistent mutations. The benign managed fixture executes a counter only through native activation. No actual installed plugin code/tree is activated, deactivated or deleted.

The sequence verifies registration without activation or preference changes; native activation; core automatic-choice option storage; two-provider core update composition; Check now preserving choices and invalidating; subsequent real wp_update_plugins rebuilding both providers using warm managed metadata; native Plugins table activation/update/details/auto controls (auto UI conditional on host policy); managed details without new-install action and unrelated details preservation; deregistration while active/auto-enabled preserving bytes/choices and clearing stale offers; next core check dropping the managed offer but retaining the unrelated provider; re-registration preserving choices; native deactivation/deletion; orphan display and explicit orphan removal. Deletion affects only test-owned files. Final actual registry/activation/automatic/recently-activated/uninstall snapshots match and owned fixture options/files are removed.

All HTTP is deterministic/mocked and package streaming is prohibited. Auto choice is exercised through core option storage and server-rendered controls, not an authenticated Plugins-screen toggle POST. Actor selection is process-local, not browser authentication; no real Multisite, minimum runtime, live network health loopback, persistent-cache/router or crash/failover proof follows. WordPress6.6 lifecycle/choice source was reviewed; runtime evidence is WordPress7.1.5/PHP8.5.4. Warning-free final lifecycle passed, all44 standalone runners passed (unsupported-environment wordpress only), and the23-case native install matrix passed. The new cache-clear-failure installation case asserts one saved registration, exact complete installed bytes, retained-state error, no activation and no temporary leak. Existing retention behavior already handled that post-save failure correctly; no installation-session code changed.


## Disposable real Multisite activation

```sh
php tests/integration/native-multisite-activation.php /absolute/path/to/standard-single-site-wordpress --create-disposable-network
```

This opt-in fixture requires native database CREATE/DROP privileges. It does not convert the supplied installation. It reuses that standard single-site configuration's connection/core through a private shadow config/settings wrapper and overrides only the runtime table prefix to a random10t_ms_* prefix. Shared custom user tables are rejected. Private content/plugin/language/temp paths are under an owned0700 /tmp directory; only production PHP is copied, excluding local planning/Git/tests. The source prefix's activation/auto/registry/home/siteurl/role option values and user count are hashed before setup and compared before cleanup. No credentials/passwords are copied into the manifest or printed.

WordPress's own wp_install/install_network/populate_network create real independent tables and a private administrator; a second real site is created through wpmu_create_blog. HTTP and mail filters are installed before bootstrap using supported preinitialized hooks. Test requests use an .invalid domain and no web server/DNS configuration. Cross-process phases require explicit completion markers, because wp_die can exit with status0; missing markers fail the orchestrator. An unexpected failure is buffered into a private diagnostic file, and failed cleanup retains the manifest rather than losing ownership information.

Cases passed WordPress7.1.5/PHP8.5.4:

- Native Network:true recognition, automatic network promotion of a false network_wide argument, explicit network activation and absence of a site-only activation entry.
- The actual registered activation callback rejects a forced false argument; this is distinct from native activate_plugin promotion.
- Fresh processes load coordinator/metadata/upgrader/network-handler hooks under actual network activation in Network Admin and site-admin contexts.
- Two sites see the same network activation option; a super-admin in site-admin context cannot use registry management.
- After real network deactivation and an intentionally forced site-only active_plugins entry, a fresh process loads no coordinator/update/upgrader hooks and renders the network-activation correction.

Final cleanup removes28 owned network/site tables plus private files/users/options. The original installation snapshot matches; an independent read confirms no10t_ms_* tables remain. Prefix collisions abort before ownership is marked; shared/custom tables are never cleanup targets. Initial fixture setup needed the same ms_global table references as core network.php; final runs require all phases and cleanup to succeed. This is real Multisite/SQL/activation evidence, not doubled is_multisite functions, authenticated browser interaction, shared updater-registry acceptance, full Network Admin management or managed-plugin network lifecycle proof. Minimum WordPress6.6/PHP8.2 and alternate caches/database routers remain unverified. Foundation checks and new fixture lint pass; no production code changed, so the full44 standalone suite was not repeated for this fixture-only checkpoint.


## Real Network Admin management and registry sharing

```sh
php tests/integration/native-multisite-activation.php /absolute/path/to/standard-single-site-wordpress --create-disposable-network --management
```

Management mode extends the existing owned-prefix fixture to two real networks and three sites. Separate workers perform actual network_admin_edit actions with native nonces, mocked metadata HTTP, fixed 303 redirects and consumed-once notices. SQL network options/transients remain enabled: no get_site_option doubles, registry read/write filters or persistent object cache. The helper lives in tests/support/multisite-management.php and is only loaded by the private worker.

Verified on WordPress 7.1.5 / PHP 8.5.4:

- Network menus and network/edit.php forms, registration through the actual handler, escaped raw names, successful manual metadata refresh and native update-cache invalidation.
- Exactly one plain schema 1 SQL registry envelope per network. Two sites share the first network's records/removals across fresh processes and switch_to_blog, without ordinary per-site registry options or new HTTP on cached views.
- The second network starts without inherited registry/metadata state, can independently register the same basename/repository, cannot reuse the first network's nonce, and cannot consume its notice. Removals are isolated between networks.
- Protected preview/review in Network Admin, network-only review storage, then separate-process native install, complete byte verification and strict network registration. The review is consumed, no temp files remain, and the native Network activate link is separate. All three sites leave the package inactive.
- A second-network super-admin using its own valid confirmation nonce cannot consume the first network's review; no metadata fetch or installation occurs.
- A real ordinary site-administrator account is denied register/remove/check/inspect/install and both views. Site-admin context denies all five actions even for the super-admin. External redirect/referrer fields do not affect fixed local redirects.

GitHub and native WordPress core/plugin/theme metadata endpoints are mocked. An initial strict mock rejected core/version-check during installation; after that fixture correction, final runs used unmodified production code. Temporary caught-exception instrumentation was confined to the owned copied updater during diagnosis and removed before final verification. No production code change was needed. Actor selection and cookie-session parsing are process fixtures, not real browser login or signed-cookie authentication. The broader managed-plugin activation/update/automatic/bulk/rollback matrix is still separate.

All 38 owned tables, private users/options and files are removed, and the source-installation snapshot remains unchanged. Cleanup has explicit phase completion checks; an independent original-connection read verifies no fixture tables remain. Targeted admin/authorization/option-storage/registry/lock/install-page regressions pass. New/changed fixture PHP lint and documentation checks pass; the full 44 standalone suite was not repeated because runtime code did not change. Real persistent object caches, concurrent MS writers/refreshes, DB routers/failover, minimum runtimes and browser/accessibility interaction remain open.


## Managed-plugin Multisite activation matrix

```sh
php tests/integration/native-multisite-activation.php /absolute/path/to/standard-single-site-wordpress --create-disposable-network --lifecycle
```

Lifecycle mode includes the management matrix and adds eight fresh-process phases through tests/support/multisite-lifecycle.php. It uses the same two real networks/three sites, private table prefix/users/files, blocked or mocked HTTP/mail, source snapshot and explicit completion/cleanup checks. No production behavior changed.

Verified on WordPress 7.1.5 / PHP 8.5.4:

- An actual ordinary site administrator is denied native activation when network Plugins-menu policy is off, then can activate the already installed normal managed plugin on site2 when enabled. Registration is unchanged and the main site remains inactive.
- A fresh site2 request executes the site-active benign fixture. Native local deactivation remains available; network-only activation and network auto-update controls are not offered there.
- Explicit super-admin network activation of the normal managed plugin and core promotion of a managed Network:true plugin preserve pre-existing site-local activation. Fresh network processes load both; both first-network sites share native auto-update flags, while the second network inherits neither activation nor preferences.
- Native Network Deactivate and auto-update UI (when permitted by host policy) remain available. Check now, active deregistration and re-registration preserve registry identity, source, local/network activation and auto flags. Registry snapshots compare canonical record ordering, not insertion order.
- Native network deactivation leaves the earlier site2 activation intact. An ordinary site administrator explicitly deactivates that remaining local instance. A subsequent fresh inactive request does not execute either fixture.
- Complete real ZIP/preflight checks reject normal→network-only and network-only→normal requirement changes while network-active and again when inactive. Installed source hashes, registry and local/network/auto snapshots stay unchanged; no extraction or replacement is performed.

The additional network-only plugin is a new owned fixture, not an edited managed installation. Its explicit deregistration and test menu/auto-setting restoration leave the original fixture records intact for the prior management-removal checks. WordPress capability/activation/deactivation APIs and native row rendering are exercised; actual login cookies and browser activation/toggle POSTs are not. The initial native-row assertion incorrectly expected a networkwide query flag; it now checks core's actual Network Admin context, action and target instead. No updater code change was needed.

The full real lifecycle/management/activation flow passes and removes all 38 owned tables and private files. The source-installation hash is unchanged; an independent database read confirms no disposable tables remain. Replacement-check, packaged-plugin, registry, admin, foundation and unsupported-environment wordpress checks pass; current PHP is 8.5.4 with a WordPress-version double for the unsupported case. WordPress 6.6 capability/deactivation source was reviewed, not executed. The full 44 standalone suite was not repeated for fixture-only changes. Minimum runtimes, real older-PHP reruns, authenticated browser/accessibility, persistent cache/DB routers, successful Multisite updates/automatic/bulk/rollback and crash/failover remain release gaps.

### Administrative markup and remaining interaction checks

The management table uses plugin row headers, a table caption, unique nonce/button IDs and basename-specific accessible names for repeated Check now and Remove registration buttons. Registration and inspection URL inputs link to visible repository-format instructions. The review table has a caption. These changes retain native WordPress controls, nonce actions and POST field names.

`tests/support/admin-markup.php` checks generated fragments for duplicate IDs, unresolved label/description references and repeated row-action accessible names. The offline administration/installation tests and native registry renderer use it. This is a focused structural regression check, not a browser accessibility audit. Native helpers were compared with [WordPress 6.6 nonce markup](https://github.com/WordPress/WordPress/blob/6.6/wp-includes/functions.php) and [submit-button attributes](https://github.com/WordPress/WordPress/blob/6.6/wp-admin/includes/template.php).

Manual checks still needed in both ordinary and Network Admin:

- Use only the keyboard to register, check and remove a registration, inspect a repository, review/cancel, install and follow the optional native activation link. Confirm visible focus, logical order and no keyboard traps.
- With a screen reader, navigate table headers and the buttons list; confirm each row action identifies the intended basename and repository instructions are announced with their fields.
- At 200% and 400% zoom and a narrow viewport, check long repository URLs, header diagnostics, notices and every action for readability and reachability.
- Submit invalid input and expired forms/reviews; confirm errors explain recovery and the required information remains discoverable. Do not infer full WCAG conformance from generated markup checks.

The markup checkpoint passed all44 standalone runners, native single-site registry render/check modes and the real two-network `--management` workflow on WordPress7.1.5/PHP8.5.4. Fixture cleanup removed38 private tables and preserved the original installation snapshot. Changed PHP lint and diff checks passed. Minimum-runtime and browser interaction coverage remain as listed above.

## Milestone 6 final acceptance audit

Milestone 6 is complete for the administration and lifecycle scope below. It is safe to proceed to self-update design; the release gaps at the top of this file remain open.

| Acceptance criterion | Evidence and boundary |
| --- | --- |
| All v1 management operations available in administration | Registry and inspection/review/install native menu/form/handler tests, user-reported public installation workflow, real Network Admin installation, and links to core Plugins controls. Full assistive-technology interaction remains unverified. |
| Unauthorized users cannot install/register | 271 offline denied requests; 50 native nonce/capability/actor/session denials; real Multisite ordinary site administrator and wrong-admin-context denials. No unauthenticated mutation handlers. Actors/sessions are fixture-selected, not signed-cookie browser requests. |
| Shared registry and correct single-site/Multisite administration | Native single-site lifecycle/provider preservation; real SQL registry sharing across two sites and isolation across two networks; network activation enforcement; normal/network-only managed-plugin activation, preference preservation and requirement-transition rejection. Successful Multisite updating/automatic/bulk/rollback remains separate. |
| Actionable errors | 37 fixed metadata/header/cache/version/asset error states; safe inspection/install fallback guidance, header corrections, retry deadlines, expired-form/review recovery and saved/retained-state messages. Errors are escaped and never imply successful empty results. |
| Native functionality retained | WordPress still owns activation, deactivation, deletion, update rows/details, manual/bulk/automatic updates and automatic-update choices. Custom screens cover repository associations, metadata checks and protected URL inspection/review/install only. |

The final audit reran `tests/check-state.php`, `tests/admin.php`, `tests/install-page.php`, `tests/admin-authorization.php`, `tests/manual-check.php` and `tests/registry-update-cache.php`, plus native registry `audit` mode and `native-standard-behavior.php`. All passed on PHP8.5.4/native WordPress7.1.5. Recent full44-runner and real two-network management/lifecycle results remain valid; they were not unnecessarily repeated for documentation-only changes. Original source/options stayed unchanged in the native fixtures.

The audit corrected stale current-status claims about pending shared-registry verification and the absence of a manual refresh control. No production PHP changed. Minimum-version execution, authenticated browser/accessibility, real health HTTP, persistent caches/routers and crash/failover remain unrun as documented above. Self-updates have no configured source or acceptance evidence yet.

## Self-update repository configuration

The checkout origin is `git@github.com:brock10t/WordPress-GitHub-Updater.git`. An unauthenticated GitHub API read confirmed matching public identity, `private=false`, `archived=false` and `disabled=false`. Plugin URI and Update URI now use the normalized root `https://github.com/brock10t/wordpress-github-updater`, including the lowercase `github.com` native-hook hostname. The managed test repository remains a separate identity.

This first Milestone7 checkpoint configures headers only. Version remains0.1.0; built-in release checks, registration-independent ownership, guarded self-replacement and successful/failed self-update acceptance are not yet implemented or verified. Do not manually register the updater to work around that boundary. Future self-update offers require the same mandatory package/replacement gates as managed plugins.

Native get_plugin_data recognized both new URI headers on WordPress7.1.5/PHP8.5.4 without requesting an update. Foundation, unsupported-environment wordpress, update-metadata, registry, upgrade-guard, repository and update-uri checks passed; bootstrap lint and git diff --check passed. Actual PHP8.2/WordPress6.6 and old-PHP reruns remain unrun. No package was fetched and no version bump, update, commit or push was performed.

## Built-in self-update metadata verification

```sh
php tests/self-update-metadata.php
php tests/integration/native-self-update-metadata.php /absolute/path/to/wordpress
```

The offline runner composes the production self reader and full metadata pipeline with deterministic HTTP/cache/discovery/DB doubles. Any ordinary/network registry option access or hook registration throws. Coverage includes fixed basename/repository/asset identity, complete selection, cache reuse, fresh installed versions, wrong/missing/disabled/host-case headers, unknown versions, renamed/missing installations, empty/equal/older releases, mismatched repository and ZIP, failed forced refresh without success fallback, forced cooldown enforcement, and changed/removed installed headers during retrieval. No package or native offer is created.

The opt-in native runner reads the actual updater's installed headers, redirects only metadata HTTP into a fixed response allowlist, uses native process-local transient caching and checks source/registry/local-network activation/automatic-update snapshots. It requires the default nonpersistent object cache and matching configured updater headers. It rejects any unexpected endpoint, including package downloads. Both the candidate and warm-cache response passed on WordPress7.1.5/PHP8.5.4 with three metadata requests and unchanged installation state. This uses synthetic releases, not public release eligibility, real self replacement, authenticated browser or minimum-runtime evidence.

New PHP lint, self-update-metadata, release-selection, api-response-matrix and foundation checks passed; diff checks passed. Native self-update hooks remain unwired pending registry-independent ownership and replacement integration. No public test-release bump is needed at this metadata-only checkpoint.

## Registry-independent self-update integration

`php tests/self-update-routing.php` exercises native adapters over real metadata/package/lock components with doubled WordPress hook/upgrader methods and real temporary ZIP/staged trees. It verifies built-in metadata/details with empty ordinary storage; a complete routed item with no registrations; coexistence with an unrelated record; manual/bulk-shaped routing; protected ZIP and staged/preflight validation; exact upgrader binding; retained lock lifetime through backup callbacks; cleanup after failure/tampering; unchanged ordinary registry; fresh header/directory gates; rejected raw exact-self/case-directory/repository conflicts and malformed storage; reserved manual registration; and rejection of a wrong packaged Update URI before its consumer executes. This is not native self replacement.

The native self metadata fixture now also calls the ordinary `Update_Metadata` adapter with actual updater headers. It receives the expected synthetic offer without a stored self entry and without downloading a package. Source, registry, activation and auto-update snapshots remain unchanged. The standalone internal reader remains unhooked; the native path uses the shared identity resolver and existing metadata adapter.

Verification passed WordPress7.1.5/PHP8.5.4: all46 standalone runners; native self metadata adapter; native-standard-behavior; all23 native installation cases; all9 native automatic scenarios; all10 native mixed-source bulk scenarios; and the full two-network/three-site `--lifecycle` flow. The first Multisite run stopped at the fixture's strict HTTP allowlist when core checked the newly wired updater repository; its38 tables were removed and original state unchanged. The final mock allows only the exact self repository and bounded release-page metadata endpoints with an empty scan, never a self package. The final run passed all phases and cleaned38 tables; independent SQL read confirmed none remain. New/changed PHP lint and diff checks passed.

These are ordinary update regressions plus composed self routing/native self metadata evidence. Successful real self replacement, booting replacement files, public self-release eligibility, failed native self-release checks, browser/minimum-runtime and the broader release matrix remain open. No plugin in the source installation was upgraded, and no test release was bumped at this checkpoint.

The packaging checkpoint passed six Python regression cases covering exact inventory/bytes, reproducibility despite mtimes, overwrite protection, dirty-source opt-in, tracked-planning rejection, missing/untracked runtime, symlinks/hardlinks and output restrictions. The actual development ZIP contains57 files; production package validation, native extraction/staged-byte matching and fresh packaged WordPress bootstrap passed on WordPress7.1.5/PHP8.5.4, with registry/activation/auto-update SQL and original main-file hash unchanged. ZIP contents include all runtime PHP and public documentation and exclude tests/tools/local planning/Git metadata. The fixture initially lacked core filesystem permission constants; initialization now goes through native WP_Filesystem with a temporary direct-method filter. This changed test setup only. Minimum runtimes, real Multisite packaged bootstrap, actual self replacement and uploaded-release acceptance remain open.

## Successful isolated native self-update

```sh
php tests/integration/native-self-update.php /absolute/path/to/standard-wordpress /absolute/path/to/wordpress-github-updater.zip v0.1.0
```

This opt-in fixture requires a standard single-site installation, native database access/advisory locks and the default nonpersistent object cache. It makes one owned non-autoloaded SQL option and private0700 shadow core/content/plugin/temp paths. It copies a complete validated release ZIP, verifies native extraction, then lowers only the private baseline's Version to0.0.9, adds a harmless execution marker and an obsolete private file. This is a synthetic baseline using the current runtime, not an actual historical release. The source installation's updater/version is never downgraded.

Separate processes prepare, upgrade, freshly load the replacement and clean up. The upgrade process boots the private active updater, uses native wp_update_plugins to compose its built-in offer, and runs Plugin_Upgrader::upgrade with the complete uploaded-asset ZIP. Mocked HTTP allows only exact GitHub metadata/package endpoints and native WordPress metadata endpoints. Full package, staged-file and replacement gates remain production code. The target's installed tree must match every ZIP payload; the obsolete baseline file must disappear. Physical/registry locks are checked before installation and through native deferred backup callbacks, then verified released. Backups, maintenance and temporary downloads are checked for cleanup.

An unrelated registration is stored in a real private SQL option; canonical registry reads are redirected to it, while canonical registry/activation/auto-update writes throw. The serialized SQL envelope must remain byte-identical through replacement and a fresh request, with no self record. The fresh worker must load the packaged coordinator/admin/update/guard hooks, omit the baseline-only marker, retain the unrelated plugin/registration and report native no_update without another download. Actual runtime-file SHA256 and canonical SQL registry/activation/auto-update/cron/email snapshots are compared, and only the owned private option/files are deleted. Explicit phase completion markers prevent wp_die/exit0 from hiding incomplete verification. Failed cleanup retains its ownership manifest.

An initial fixture setup incorrectly overrode cron reads before bootstrap without blocking cron writes, causing core to rewrite the development site's cron option. The exact prior bytes were recovered from full binary-log before-images and restored with an atomic current-value comparison. Final independent SQL readback matched the original value. The fixture now blocks cron writes before bootstrap as well as overriding its reads; corrected full runs preserve the restored cron and all other checked source state. Read overrides alone are not write isolation. Initial preparation also used a staging check on an installed tree; it now correctly uses check_installed without weakening any production gate.

Verified WordPress7.1.5/PHP8.5.4: active native0.0.9 fixture→0.1.0 complete package, full installed bytes/obsolete-file removal, retained backup ownership/cleanup, fresh native replacement bootstrap/no_update, private SQL registry preservation and source runtime/options preservation. Independent SQL checks confirm no private self-update options remain and the restored cron is unchanged. Self-routing, validated-handoff checks, new fixture lint and diff checks pass. Production PHP did not change; the full46 standalone and prior ordinary native matrices were not repeated. Live public self releases, actual historical updater code, unavailable/invalid self releases, authenticated browser, automatic/Multisite self replacement, real health HTTP, minimum runtimes and crash/failover remain separate coverage.

## Self-update failure and recovery verification

```sh
php tests/integration/native-self-update.php /absolute/path/to/standard-wordpress /absolute/path/to/wordpress-github-updater.zip v0.1.0 failures
```

Failure mode extends the same protected fixture with26 scenarios from `tests/support/self-update-failures.php` before the healthy update/fresh-bootstrap phases. Every scenario gets a fresh process loading the unchanged active0.0.9 baseline; HTTP and metadata cache are process-local. A final fresh worker recovers an eligible offer, then the existing native update worker installs the valid complete0.1.0 package and another fresh worker verifies it. Read overrides and their write guards are installed before bootstrap; original runtime and SQL registry/activation/auto-update/cron/email snapshots and the unrelated real private SQL envelope remain unchanged.

| Coverage | Native assertions |
| --- | --- |
| Metadata timeout,404,403,429,503, malformed JSON, wrong/private repository, later-page timeout | No self offer or false native no_update, exact error code and fixed diagnostic state, no download, active hooks and baseline bytes preserved |
| Invalid stable tag, missing/duplicate/foreign ZIP metadata | No fallback offer or download; even a supplied source-archive URL cannot substitute for the missing uploaded asset |
| Empty completed scan, prerelease-only, draft-only | Healthy no_releases remains distinct from an error; no invented native available/installed release version |
| Server cooldowns | Forced internal checks retain future retry deadlines and send no additional HTTP |
| Failed forced refresh after a healthy offer | No old-success fallback; explicitly reinserting the stale core offer still fails fresh guarded selection before download |
| Download404/foreign redirect, corrupt ZIP CRC, traversal path, wrong packaged Version/Update URI, incompatible PHP/WordPress and unsupported dependencies | Exact native skin error, one bounded download attempt, no extraction or pre-install/deactivation callback, unchanged baseline and no temporary/backup/maintenance/lock leak |

Each failure checks installed-tree fingerprints, active updater/coordinator/admin/update/guard hooks, preserved unrelated registry/source/choices, and lock/resource cleanup. Fresh bootstraps plus the final successful full update establish recovery without changing actual source versions or requiring a new public release. The native AJAX skin retains exact error codes when `Plugin_Upgrader::upgrade()` returns null for pre-download failures; the first test assertion incorrectly required a returned WP_Error and was corrected to inspect native skin errors. The contracts were checked against official [WordPress6.6 AJAX skin source](https://github.com/WordPress/WordPress/blob/6.6/wp-admin/includes/class-wp-ajax-upgrader-skin.php) and [plugin upgrader source](https://github.com/WordPress/WordPress/blob/6.6/wp-admin/includes/class-plugin-upgrader.php). No production behavior changed.

All26 scenarios, recovered offer, complete healthy self replacement and post-update bootstrap passed on WordPress7.1.5/PHP8.5.4. Private SQL option/files were removed; an independent SQL read confirmed no fixture options remain and cron structure is valid. Per-worker direct SQL snapshots matched, including cron. Self-update-metadata, self-update-routing, api-response-matrix, check-state, release-selection, asset-downloader and packaged-plugin regressions passed; changed PHP lint and diff checks passed. No full46 standalone repeat was needed for fixture-only changes.

**Milestone7 is complete within this recorded scope.** Native single-site manual self-update and failure recovery, complete package bytes, registration preservation and fresh loading have evidence. Live public/historical updater releases, authenticated browser, automatic/Multisite self replacement, persistent caches, real health HTTP, minimum runtimes and crash/failover still need the Milestone8 release matrix. Process-local cache recovery is not evidence of cross-request cooldown persistence or permission to bypass a live server wait. No publication, source version bump or v1 release certification follows from this checkpoint.

## WordPress standards remediation verification

The full runtime WordPressCS ruleset passes with zero errors and warnings. Formatting and documentation were corrected throughout the shipped PHP; no rule families were excluded. The68 line-local explanations recorded in `tools/phpcs-audit.json` cover prepared uncached lock queries, strict validation in callees, already-escaped markup, stable machine identifiers, checked local filesystem operations, bounded streams, scoped warning handling and required callback signatures. Preserve those reasons when editing nearby code.

The behavior-preserving code changes are limited to reviewed condition operand ordering, replacing short ternaries explicitly, preserving the publication/ID comparator and renaming two private reserved-word parameters. Public callback signatures, schema/identities, package limits and authorization policies are unchanged. Initial automated formatting tried to capitalize the lowercase package error suffix; token comparison caught it, and the original machine identifier was restored with a specific explanation. Documentation processing was corrected to respect UTF8 byte offsets before lint and runtime verification. All53 files lint; a token comparison against saved pre-edit sources matches exactly after only the explicit reviewed transformations, excluding comments/whitespace/optional trailing commas.43 files preserve their executable token sequence without those transformations.

Passed on WordPress7.1.5/PHP8.5.4 with the installed XML/cURL/mbstring/ZIP extensions: all46 standalone runners and six Python packaging cases; native release validation/extraction/fresh bootstrap; registry rendering/check/audit; ordinary lifecycle; all23 native installation cases; all9 automatic scenarios; all10 mixed-source bulk scenarios; all26 self failure/absence scenarios followed by valid full self replacement/fresh loading; and the complete real two-network/three-site lifecycle. Native cases ran sequentially with protected private fixtures and source/SQL snapshots. The self tests used a newly built ZIP containing the reformatted runtime, so the old packaged code could not mask regressions. ZIPArchive is now available for native extraction; this extends the earlier environment's PclZip coverage.

Private SQL options/tables/files were cleaned; original registry, activation, auto-update and checked cron/email state remained unchanged in the guarded fixtures. New native checks used mocked HTTP and process-local actors/caches as documented in their sections. The subsequent runtime matrix above closes the minimum-version and old-PHP rerun gaps. Authenticated browser, real health HTTP, persistent caches/routers/crash/failover and the broader self-update matrix remain open. Passing standards and these regressions does not replace that release matrix. No system tooling workaround, source version bump, commit or publication was needed for remediation.
