# Native maintenance PHP cache investigation

The isolated native WordPress check reproduced stale `.maintenance` execution without loading the updater or bootstrapping a database. This identifies a native dynamic-PHP/opcode-cache interaction in the private listener; it does not establish production impact or certify default-cache deployment.

Run the container-only comparison:

```sh
python3 tools/runtime-matrix.py --current-wordpress /path/to/wordpress --output /tmp/new-private-output --maintenance-cache-only --php 8.2 8.5
```

The private listener loads the target core’s `plugin.php` and `load.php`, then invokes its unchanged `wp_is_maintenance_mode()`. It creates only its own temporary maintenance file. The initial file mtime is deliberately aged five seconds to prime the cache; a subsequent unlink/rewrite supplies a new timestamp in the next second. Every request uses the nonce derived from the current raw bytes. This is an intentional cache-state reproducer, not a claim that ordinary updates always prime that state.

Authoritative isolated report: `/tmp/10t-maintenance-isolation-20261213-second/report.json`, six passing top-level results on PHP8.2.36/8.5.13 × WordPress6.6/local7.2. Each pair executes three modes and three requests per mode (36 total):

| Listener configuration | Rapid rewrite | After 3.1 seconds |
| --- | --- | --- |
| Opcode cache enabled, revalidation interval 2 | Native maintenance true; interpreted timestamp stale despite valid current-file nonce | Current timestamp; native maintenance false |
| Opcode cache enabled, revalidation interval 0 | Current timestamp; native maintenance false | Current timestamp; native maintenance false |
| Opcode cache disabled | Current timestamp; native maintenance false | Current timestamp; native maintenance false |

The default-cache negative control is expected to reproduce the stale value. Its successful reproduction is not a successful health check. Earlier failing mixed-update aggregates remain failed. The first isolated attempt failed because its minimal fixture omitted core’s `MINUTE_IN_SECONDS` constant; the corrected run supplies that constant and leaves the native function unchanged.

Full Multisite comparison uses the existing mixed-result cron, notification, rollback, fresh-worker and real HTTP assertions:

```sh
python3 tools/runtime-matrix.py --current-wordpress /path/to/wordpress --output /tmp/new-private-output --multisite-mixed-only --mixed-listener-opcache always-revalidate --php 8.2 8.5
```

`off`, `always-revalidate`, and `default` are explicit private listener configurations. The override is rejected outside this audit. No production PHP, OPcache configuration, maintenance bypass, native health nonce or release payload is changed. Cache-enabled immediate-revalidation success cannot waive default-interval failures. Apache/FastCGI/shared worker and actual deployment web/cron cache contexts remain separate verification work.

All runs use private containers, internal networking, no host mounts or exposed ports. Metadata/download responses remain mocked; native health HTTP uses a separate actual PHP listener. Mail is intercepted before SMTP. Reports retain cleanup status, exact image identities and runtime results.

Full-flow report `/tmp/10t-ms-mixed-revalidate0-20261213-reused/report.json` passed all10 top-level results/all52 named phases on all four runtime pairs:16 native cron runs,32 items (20 successful replacements/12 restored post-install failures), eight mixed/four success captured network-admin notices, four notification opt-outs,20 real HTTP probes and32 plugin checks in16 fresh secondary-site workers. Every HTTP row reports active opcode caching, revalidation interval0 and matching raw/interpreted/request maintenance state. Cleanup completed; independent labeled container/network inventories are empty.

Temporary-file quota stopped three staging attempts before containers/network creation; their failed reports are retained and not counted. The full-flow run reused the isolated run’s identical input via hard link after comparing all project fixture/public-document bytes, candidate ZIP and copied current-core bytes. This changed only input staging, not native execution or assertions; report records provenance. Five older completed inputs were losslessly recompressed to XZ, verified against SHA256 of the complete decompressed original tar stream before removing gzip encodings; their reports retain original gzip hashes and new archive hashes. Logs, candidate ZIPs and all tar contents remain. The first isolated failed run’s regenerable input was removed with that fact recorded.

Both passing ZIPs retain frozen candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`;59 public payloads and53 production PHP hashes remain unchanged. Source/candidate-sidecar readiness totals345 passing top-level results; publication remains blocked. No production fix, host configuration change, test version bump, commit or publication occurred.
