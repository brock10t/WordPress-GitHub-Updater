# Security-sensitive path review — 2026-12-13

This is a trust-boundary source review and regression checkpoint for development0.1.0. It is not an independent penetration test or release certification. `security-review.json` records the exact53 shipped PHP file hashes; the inventory identifies the reviewed implementation, not a claim that every line received an independent audit. Development tests/tooling and this report are excluded from release ZIPs.

## Finding SR-001: metadata expansion before the application size check — fixed

The metadata client requested identity encoding and set WordPress's response byte limit, but did not prevent bundled Requests from inflating an encoded body after the transport limit and before returning it. A small encoded response could therefore exceed the intended metadata memory bound before `strlen`/JSON validation ran. This is a resource-exhaustion hardening finding, conditional on an unexpected encoded API response; no live GitHub exploit or ordinary repository-owner control over response encoding was established.

Source checks covered the official6.6 archive and local7.1.5 core. The bundled Requests `requests.before_parse` dispatch precedes `parse_response`, which calls `decompress` when Content-Encoding is present. `WP_HTTP_Requests_Hooks` exposes that dispatch as `requests-requests.before_parse`. Merely setting WordPress's documented `decompress=false` is insufficient on this parser path. References: [6.6 Requests](https://github.com/WordPress/WordPress/blob/6.6/wp-includes/Requests/src/Requests.php), [native hook bridge](https://github.com/WordPress/WordPress/blob/6.6/wp-includes/class-wp-http-requests-hooks.php).

`Api_Client::request` now installs a synchronous, exact-URL guard before calling native HTTP and removes it in `finally`. The guard uses the parser's CRLF/unfolding rules, checks every encoding declaration and discards unsupported encoded bodies before parsing. It removes body/transfer encoding and length fields while retaining status and retry headers. Successful encoded metadata fails with the existing safe invalid-response diagnostic; encoded429/5xx responses can still retain server cooldown guidance. Identity remains supported. A post-response encoding check covers trusted HTTP short-circuit/cache responses. No remote text, credentials or signed URLs are added to diagnostics.

Compatibility tradeoff: a server that ignores the explicit identity request and encodes metadata is rejected. The guard depends on the tested native Requests bridge, and its regression should run when core changes. It does not replace WordPress transport/TLS/DNS trust or establish bounds for arbitrary custom transports or malicious privileged plugins.

The container-only `native-http-encoding.php` uses actual bundled Requests, native hook dispatch and a deterministic transport, without networking or a database. Its unguarded negative control exhausts a16MiB subprocess limit while expanding a32MiB payload whose compressed bytes are below the transport limit. The guarded gzip, duplicate/folded encoding and rate-limit vectors pass under that limit; identity, unrelated-request preservation and exception hook cleanup pass. This is a parser regression, not a claim that a full WordPress application runs in16MiB.

## Reviewed boundaries

| Boundary | Source review and retained contract | Verification |
| --- | --- | --- |
| Bootstrap/composition | Runtime/header guards precede modern classes; Multisite requires network activation; hooks do not fetch or mutate on registration | Foundation/unsupported-environment suites; prior native installation/runtime evidence |
| Admin authorization | Site versus Network Admin context, native capabilities, POST/scalar/bounds checks, unslashing and site/network/target-bound native nonces before mutations | Admin authorization271 denials, admin/install-page/manual-check suites; prior native route/nonce audits |
| Output and navigation | Repository/header text escaped; fixed local303 redirects; short per-actor/scope notices; fixed error copy; separate native activation link; no raw remote error reflection | Admin/page/information/check-state suites and prior server-rendered checks |
| Review identity and replay |32-byte random tokens hashed at rest; actor/session-HMAC/scope binding;15-minute expiry; locked consume before confirmation; no posted path/repository permission token; fresh identity/ZIP hash/authorization checks | Review record/storage/service and install-coordination suites; prior fresh-request Network Admin evidence |
| GitHub metadata and cache | Literal safe HTTPS origin/TLS/no redirects, pinned API, bounded complete scans, strict public identity/tag/asset selection, no archives/prerelease fallback, empty/error distinction, cooldown-preserving force/invalidate | API/cache/selection/response matrix plus SR-001 native parser regression |
| Asset download | Exact asset endpoint and bounded manual literal-host redirects; first CDN host/path pinned; no auth/cookies; size/hop/time/encoding checks; private temporary-file lifetime | Asset-downloader suites and native install/update cases |
| Archive and packaged identity | Full raw ZIP record/type/path/conflict checks, CRC/actual expansion limits, bounded same-stream payloads; exact main/version/URI/runtime gates; no evaluation during inspection | Manifest/inspector/contents/header/package suites, memory/missing-zlib vectors and native negative cases |
| Destination and staged bytes | Canonical direct filesystem; installed basename/repository/version and absence/conflict checks; no link/hardlink/special-file aliases; entire staged tree fingerprinted against protected ZIP | Destination/replacement/staged/handoff suites and native tamper/conflict cases |
| Registry and locking | Plain schema envelopes and exact outer-key identity; malformed state not overwritten; no silent self registration; prepared named-lock SQL; physical-root then registry scopes, ownership/reconnect checks and cache refresh | Registry/storage/lock/coexistence suites; prior actual multi-network SQL audit |
| Native mutation and cleanup | Exact upgrader/token/context bindings; guards before native deactivation/copy; repeated protected/staged checks; backup leases through health/shutdown; ownership-checked cleanup or conservative retention | Native manual/automatic/bulk/install and full manual/automatic self-replacement regressions |

No second confirmed defect was established in these reviewed boundaries. This is not proof that no other defects exist. The documented lifecycle assumptions remain part of the result.

## Evidence and limits

Run `tools/runtime-matrix.py --security-review-only --php 8.2 8.5` with the standard current-core/output arguments and a new private output directory. Evidence is `/tmp/10t-security-20261213-first/report.json` and per-case logs:

- All46 standalone suites passed on each branch; the host PHP8.5.4 standalone run also passed.
- PHP8.2.36/8.5.13 × official WordPress6.6/local7.1.5 passed the native parser regression and critical native manual8/automatic9/bulk10/install23 scenarios per pair (200 named completions).
- Each pair also passed26 self failure/absence profiles, healthy recovery/manual replacement/fresh target bootstrap and automatic opt-out/eligible replacement/mocked health/fresh target bootstrap.
- All126 top-level results passed; temporary SQL options/files/containers/networks were cleaned. Native replacements targeted only disposable containers. The authorized source fix changes the workspace Api_Client; host database/version/activation/auto choices and managed1.0.1 were preserved.
- Full runtime WordPressCS remained0 errors/0 warnings. Two new line-local exceptions retain the exact native Requests hook name; no security rule family was disabled.

Trusted administrator-selected plugin code remains arbitrary code: public repository identity and safe packaging are not code-safety signatures. Privileged plugins, database writers, custom HTTP/cache/filesystem/DB routing and uncooperative filesystem writers are outside the isolation guarantee. Advisory locks require a stable shared primary connection and cooperative writers; validation/copy is not crash-atomic.

Authenticated browser/accessibility and negative interactions, live public/historical self baselines, real HTTP health, full cron/email runs, automatic self-failure/rollback, successful Multisite update/automatic/bulk/rollback/self replacement, persistent caches/DB routers and crash/failover remain release gaps. This review does not mark the release acceptance criteria complete.
