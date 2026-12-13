# Native Multisite self-updates and rollback — 2026-12-13

This follow-up uses the frozen v1.0.0 review ZIP on a private real two-site network. It adds test fixtures and verification records only; shipped PHP, public documentation and candidate ZIP bytes stay unchanged. The public documents predate this evidence and should be refreshed when the next candidate is assembled.

```sh
python3 tools/runtime-matrix.py \
  --current-wordpress /absolute/path/to/development-wordpress \
  --output /tmp/10t-multisite-self-new-run \
  --multisite-self-updates-only --php 8.2 8.5
```

`native-multisite-activation.php --self-updates` is restricted to runtime-matrix containers. It natively installs the complete ZIP while inactive, network-activates the updater, creates a second site, registers an unrelated plugin in the actual shared network registry, and activates that plugin on the second site. Network automatic choices include both plugins; the second site's separate automatic choices are preserved too. The updater retains its built-in identity and must never acquire a stored self record.

Each case extracts the full target ZIP into the owned updater tree, changes only its private main header to0.0.9, appends a loaded-baseline marker and adds an obsolete file. This is a synthetic older baseline containing the current coordinator, not a historical/public release. The next worker must freshly load it before checking the production native self offer.

| Case | Replacement and fresh-process evidence |
| --- | --- |
| manual | Native network-active manual replacement; exact complete target tree and fresh second-site target code/no_update |
| automatic | Network automatic opt-out denies download; opt-in then succeeds with one mocked health request; fresh target |
| fatal | Mocked fatal health result produces native successful rollback; exact baseline and fresh second-site baseline/healthy offer; healthy automatic retry and fresh target |
| loopback | Mocked health transport failure produces native successful rollback; same full restoration/fresh recovery sequence |
| postinstall | Injected post-install error restores baseline before health; fresh baseline/healthy offer, automatic retry and fresh target |

Every automatic attempt, including each healthy recovery, first checks opt-out using a process-local network-option read filter; no canonical preference is changed for this check. Installation must own both physical-root and network-registry advisory leases. Health callbacks require those leases plus native backup and maintenance files. A deferred shutdown observer checks retained lease ownership; after shutdown both locks, backup, maintenance and temporary files must be gone.

Full tree hashes cover all target documents/runtime files and the baseline-only marker/obsolete file. Successful replacement also passes production `Staged_Files::check_installed` against the same complete target ZIP. Every restored or updated fresh worker boots the second site with the updater still network-active, executes the appropriate baseline/target and unrelated plugin code, reads the actual shared registration without creating site-local storage, and checks native coordination/metadata/Network Admin hooks. Fresh rollback checks recover an eligible offer without downloading; fresh target checks require no_update without downloading.

Before bootstrap, guards reject unexpected activation/registry/automatic preference mutations and suppress cron/email writes. Canonical raw SQL snapshots cover both sites' active/automatic/registry/cron values and the network's registry/active/automatic/email values. They and unrelated plugin bytes must remain unchanged after every operation. Explicit phase completion markers prevent an early zero-exit `wp_die` from passing; each matrix pair requires all22 named phases.

Actual Multisite bootstrap, database, native filesystem/upgrader/automatic/rollback APIs and fresh PHP processes are exercised. Metadata/download/health HTTP is mocked, mail blocked, actors/transient caches process-local and cron/email writes suppressed. This does not establish live HTTP health, browser or complete scheduled behavior, public/historical self baselines, persistent caches, routers, concurrency or crash/failover behavior. Licensing and the overall release-readiness gates remain open.

The final audit `/tmp/10t-ms-self-20261213-final/report.json` passed10 top-level results and all88 named phase completions on PHP8.2.36/8.5.13 × official WordPress6.6/local public core7.2. It verifies12 fault rollbacks/fresh restored-baseline loads,12 healthy automatic recoveries,20 complete successful replacements,32 fresh second-site checks and28 automatic opt-out denials. Existing ordinary Multisite updates passed the separate control `/tmp/10t-ms-self-ordinary-control-20261213/report.json`:5 top-level results,24 operations and24 fresh second-site checks on PHP8.2/both cores. Both report complete owned-resource cleanup, independently confirmed by empty Docker label inventories.

Two preliminary attempts failed and are not counted as passing audits: `/tmp/10t-ms-self-20261213-first` omitted the JSON Content-Type on mock metadata, causing the production validator to withhold offers; `/tmp/10t-ms-self-20261213-diagnostic` then hit an unloaded metadata adapter in diagnostic-only fixture code. The mock header was corrected and that diagnostic removed before the final run. Both failed attempts completed cleanup. No production validation was changed or bypassed.

Final/control ZIPs match the frozen candidate SHA256 `673c867a30b435e380222eb9cbafa56d8003f14cf5b5d881f0a99e87c3ca2f2e`; all59 candidate payloads and53 shipped PHP hashes match the existing source/security/standards inventories. The readiness source/sidecar now record229 top-level results while retaining publication_allowed=false. No license is assumed, no external test version bump is needed, and nothing was committed, tagged or published.
