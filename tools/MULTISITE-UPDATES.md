# Native Multisite updates and rollback — 2026-12-13

This follow-up audits managed-plugin replacement on a real disposable two-site network with the frozen v1.0.0 review candidate network-active. It adds test tooling only; shipped PHP, public documentation and the candidate ZIP remain unchanged. The public documents predate this evidence; refresh them when assembling the next candidate after outstanding decisions.

Run with rootless Docker and a new private output directory:

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-multisite-updates-new-run \
  --multisite-updates-only --php 8.2 8.5
```

The container-only `--updates` mode in `native-multisite-activation.php` installs the complete candidate using native `Plugin_Upgrader`, network-activates it, creates a second site and prepares two explicitly registered synthetic plugins. One is site-active on the second site; the other has `Network: true` and is network-active. A third plugin uses an unrelated update provider and is active on the first site. Each independent operation starts from complete known1.0 files and explicitly prepared activation/automatic choices, then targets1.1. No user's installation or preferences are used.

| Case | Native operation and expected result |
| --- | --- |
| manual-site | Network Admin context updates a plugin active on the second site; activation remains site-specific |
| manual-network | Updates the network-only, network-active plugin |
| manual-post-failure | Injected post-install error restores the complete network plugin baseline |
| auto-inactive | Automatic update of an inactive ordinary plugin; it remains inactive and has no active-plugin health request |
| auto-site | Automatic update from the active second-site context; one healthy mocked native health request |
| auto-network | Automatic update of the network-active plugin; one healthy mocked native health request |
| auto-optout | Network automatic opt-out denies replacement/download despite site-local opt-in values |
| auto-fatal | Mocked fatal health result produces native successful rollback and exact baseline bytes |
| auto-loopback | Mocked loopback failure produces native successful rollback and exact baseline bytes |
| auto-install-failure | Injected post-install failure restores baseline before a health request |
| bulk-success | Native mixed-provider bulk run replaces the unrelated, site-active and network-active plugins in order |
| bulk-invalid | Corrupt managed ZIP fails its item; unrelated and subsequent network items succeed without a fallback |

Every case checks exact resulting main-file bytes and directory inventory; canonical SQL registry, site/network activation, automatic choices, cron and email snapshots; unchanged full updater tree hash; physical-root and network-registry advisory lease ownership during protected installation/health; and final lease, temporary file, native backup and maintenance cleanup. Guards are installed before bootstrap, reject unexpected activation/registry/automatic preference writes, and suppress cron/email writes. Tests deliberately retain this isolation rather than claiming full scheduled behavior.

After each case a separate PHP process boots the second site, checks all shared plugin bytes and SQL snapshots, executes active ordinary/network code at the expected version, and verifies the native updater hooks and shared registration remain available without creating a site-local registry. Parent and worker completion markers prevent a zero-exit `wp_die` from passing; the matrix also requires all24 operation/fresh-verification scenario markers per pair.

The final audit `/tmp/10t-ms-updates-20261213-final/report.json` passed all10 top-level results on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2:48 operation cases and48 fresh second-site checks. This includes16 injected rollback cases, with full baseline restoration and fresh code loads. The local core now reports7.2; previous recorded7.1.5 audits remain historical evidence, not reruns on that version. The existing registration and real two-network management control also passed on PHP8.2.36/both cores, recorded in `/tmp/10t-ms-updates-management-control-20261213/report.json`.

The first attempt stopped on an unparenthesized ternary in the new test routing before any network case; it is a failed run, with complete Docker cleanup. The corrected second run passed all cases. It exposed a missing fixture `REMOTE_ADDR` value in the newer core's private log; the final fixture supplies loopback explicitly. The final run includes that correction, explicit scenario counts, file inventories and fresh updater-hook checks. Reports preserve exact image IDs, public core provenance, input checksums and owned-resource cleanup; no host mounts or published ports are used.

The candidate and both final/control packages retain SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`. All59 candidate payloads and53 runtime PHP hashes remain unchanged. Planning files remain local and excluded.

Actual database, Multisite bootstrap, filesystem, native update/automatic/bulk/rollback APIs and fresh PHP processes are exercised. Metadata/download/health HTTP and mail are mocked or blocked; actors and transient caches are process-local. This does not verify live HTTP health, browser interactions, full cron/email, persistent caches, routers, crashes or concurrency. The updater itself is preserved, so Multisite self-replacement/rollback remains a separate open gap. Licensing and other readiness gates remain open; nothing is committed, tagged or published.
