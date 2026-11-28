# Installation design

This document describes planned M5 behavior. Repository URL installation is **not implemented**. Existing registered-plugin updates remain governed by their current package and native-upgrader gates. Unhooked metadata selection and read-only ZIP package identity discovery are implemented; read-only destination preflight is also implemented; preview and actual installation remain planned.

## Scope and user flow

V1 accepts a public `https://github.com/owner/repository` URL. It installs one directory-based plugin from a stable published release with an uploaded ZIP, then registers its exact installed basename. Repository, ZIP directory and main PHP filename are separate identities. Source archives, private repositories, themes, monorepo packages and overwriting existing directories are outside this flow.

The proposed administration flow is:

1. Submit a repository URL for inspection. Validate context, permissions, nonce and strict URL identity before network requests.
2. Find the highest supported numeric stable release from a completed validated release scan. Identify one uploaded portable `slug.zip` candidate, validate its endpoints and download it within existing limits.
3. Inspect the complete ZIP and its payloads without extracting or executing them. Discover the exact root/main file and validate declared version, matching Update URI and runtime requirements. Check destination and registry conflicts.
4. Show an escaped review: plugin name, exact basename/destination directory, canonical repository, version, asset name/size and declared requirements. Explain that public repository identity does not establish code safety. The affirmative action is **Install and register**; activation is separate.
5. On confirmation, recheck permissions and bound server-side state, acquire coordination, retrieve the current release again, download again and repeat all gates. Reject changed selection or bytes and require a fresh review.
6. Use WordPress's native upgrader with an absent destination and overwrite disabled. Verify installed identity/content, then register under the same coordinated scope. Leave the plugin inactive and preserve automatic-update choices.
7. Offer a separate native activation action after success, subject to native capabilities, nonce and site/network context. Installation itself never activates code.

The first implementation will be a metadata-only discovery component, followed by package identity discovery. The form comes after the validation components; it must not expose an install action before the complete flow is enforced.

## Release and asset selection

Reuse `Repository`, `Cached_Releases`, completed-scan validation, stable numeric tag normalization and numeric comparison. New installation has no installed version: do not feed a fabricated `0.0` baseline to `Release_Check` or `Release_Selector`.

`Installation\Release_Discovery::select($completed_releases, $repository)` now chooses the highest numeric stable version, including a legitimate `0.0` release. Retain the existing conservative policies: any unsupported stable tag blocks selection, equivalent highest versions across releases are ambiguous, and a bad highest release never falls back to an older release. Publication order is not version priority.

Proposed v1 asset policy: select only when the chosen release contains exactly one eligible portable `slug.zip` uploaded asset. Ignore clearly non-ZIP supporting assets; malformed asset metadata, duplicate ZIP names or multiple plausible ZIP assets block discovery. Do not download several archives to guess which one the user intended. An ambiguity error should explain how to publish one unambiguous WordPress-ready asset. Support for explicitly choosing among several plugin packages can be designed later.

The ZIP filename provides an expected root name, not proof of archive identity. Bind repository, original tag, asset ID, exact filename, API/browser endpoints and declared size using the existing endpoint rules. Enforce the download size cap before requesting payload bytes. `Release_Asset::select()` currently requires a `Registration`; the shared private exact-name validator now serves installed selection and `Release_Asset::discover($release, $repository)` without constructing a fake main-file registration. Keep installed-update behavior and error contracts covered by regressions.

## Discover identity before extraction

Existing `Archive_Manifest`, `Zip_Inspector`, `Zip_Contents` and `Packaged_Plugin` all take an already-known `Registration`. They cannot directly establish an unknown plugin's main file.

Introduce a narrow discovery path which shares the same strict ZIP record parser, raw portable path/type/resource policy and actual payload integrity checks. The planned sequence is:

- Validate every raw record and the entire one-root manifest against the expected asset root, without requiring a main file yet. Preserve raw names/duplicates and all current rejection rules and bounds.
- Validate actual CRCs, stream endings and expanded-byte limits for every payload. Collect only bounded first-8-KiB prefixes of root PHP files under the existing 64-file cap.
- Parse those prefixes with `Plugin_Headers`. Require exactly one root PHP file with a nonempty Plugin Name; reject absent/ambiguous entry points. Do not derive the main filename from the directory or repository.
- Construct the exact `Registration` only after discovering its basename, then enforce the existing full registered-identity/package policy, selected version, repository Update URI and runtime requirements. Require a matching Update URI; new installs cannot be pending registrations. Unsupported `Requires Plugins` remains blocked.

Do not weaken the public installed-update gates to permit unknown identities. New discovery APIs must fail closed and compose the same internal checks; caller-supplied entry lists or a cached manifest cannot approve an archive. No extraction occurs until complete raw archive, payload, header and compatibility validation passes on the protected bytes.

## Review state and confirmation

Proposed confirmation lifetime: 15 minutes, one pending review per user/network context. Store only versioned plain server-side records: actor/session binding, context, canonical repository, selected release/tag/version, asset identity, discovered basename, ZIP SHA-256 and expiry. No ZIP bytes, reusable temporary paths, PHP objects or signed redirect queries are retained between requests. Delete the preview ZIP in its downloader's synchronous cleanup scope.

Use a cryptographically random token and native action nonce. Neither the nonce nor a submitted basename/package URL is an approval record. Confirmation reads the server record, verifies actor/session/context/expiry, and consumes it once under coordination; replay or uncertain consumption requires a fresh review. Preview state writes must participate in that same short registry coordination scope so replacing a pending review cannot race confirmation. Refresh backing cache state before the locked read/consume, as with existing registry/cache operations. Exact state storage/consume APIs need implementation-level tests before handlers are wired.

Redownload after confirmation and compare the exact protected ZIP SHA-256 as well as selected release/asset/registration fields. Republished or changed assets require review again even when tag, ID and size are unchanged. Respect server cooldowns during forced retrieval; confirmation never overrides them. Repeat destination and compatibility checks immediately before mutation. No locks span human review time.

## Destination, coordination and registration

Require native `install_plugins` and `update_plugins` capabilities; Multisite additionally requires the established Network Admin and network-management capabilities. Existing administrator-only context/POST/scalar/unslashing/nonce/escaping/fixed-local-redirect conventions apply to every submission. Caller capability checks are independent of library validation. Real Multisite verification remains required.

Before installation and again at mutation, reject:

- Any existing target directory, file, symlink or case alias, including an empty directory or unregistered installation. Never offer an overwrite shortcut.
- Existing repository/basename/directory registration conflicts, orphan records and ambiguous installed entry points.
- The updater's reserved identity, unsafe/aliased plugin roots, incompatible requirements, or unavailable filesystem/coordination.

Retain the current initialized direct-filesystem, canonical-path and stable-primary-DB restrictions initially. Acquire the physical plugin-root lease first, then the registry lease, and hold both across protected validation, private staging, native copying, installed verification, registration and cleanup. Registry mutations must remain owned by `Registry`; do not save raw `Option_Storage` snapshots or recursively reacquire `Registry_Lock` through public `register()` while it is already held.

A Registry-owned coordinated installation operation is proposed: authorize and acquire its lease, invoke the bounded installation callback, then call its existing private strict registration checks without another lock acquisition. The operation must account for verification/cleanup and uncertain storage outcomes before releasing scopes. The exact API is a later small task, not permission to bypass mutation ownership.

Native session approval must be separately bound to new-install phase, exact fresh upgrader instance, protected ZIP, private working/source paths and absent target. Use native install/copy with overwrite disabled; never grant an installed-update token to a new install. Existing upload/install routes do not protect raw extraction early enough for this purpose. Reuse staged payload fingerprints and recheck before native copying; verify the newly created tree and exact main-file discovery afterward without executing plugin PHP.

## Failure and recovery

Filesystem copying and option persistence cannot be one atomic transaction. A nonce, advisory lock or native success result cannot promise crash-safe installation.

Before mutation, failure leaves no destination or registry record. After a partial copy or failed registration, cleanup may remove only the directory created by this operation, while ownership and original identity/content observations still justify doing so. Never recursively delete an unrelated or changed target. Registry readback must distinguish confirmed unsaved state from a save which succeeded before an error; do not delete files underneath a possibly valid saved registration.

If ownership is lost, state cannot be established or cleanup fails, report incomplete/uncertain completion and retain diagnostic identity for inspection. Do not claim rollback, retry blindly, register partial code or activate anything. Routine cleanup/registration outcomes and connection-loss/interruption handling need explicit tests; cross-request recovery policy is still an implementation blocker before enabling installs.

## Implementation checkpoints

| Order | Checkpoint | Required evidence before proceeding |
| --- | --- | --- |
| 1 | Pure new-install release/asset discovery | Numeric selection without installed state, malformed/ambiguous assets, no fallback; existing metadata regressions |
| 2 | Unknown main-file package discovery (read-only component implemented) | Real malicious ZIPs, bounded full integrity, exact single entry point, no extraction; installed-update regressions |
| 3 | Read-only destination/registry preflight | Existing/aliased/orphan/duplicate identities rejected without mutation |
| 4 | Preview and bound single-use confirmation | Capabilities/nonces/context, safe views, expiry/replay/change/cooldown races, no persistent ZIP paths |
| 5 | Native installation and registry-owned completion | Absent-target binding, staged/installed hashes, registration failure/uncertainty and owned cleanup |
| 6 | Separate activation and composed acceptance | Native activation choice, offline failures, disposable native single-site/Multisite installation |

All M5 installation acceptance criteria remain unchecked. The metadata-only `Release_Discovery` component now implements checkpoint 1 and remains unhooked. No package discovery, preview/confirmation, installation or HTTP action is implemented.

## Documentation checkpoint

Keep README focused on purpose, requirements, supported behavior, setup and usage. Split the accumulated internals at the M5 design/preview checkpoint, before the new installation workflow adds substantial user documentation:

- `ARCHITECTURE.md`: implemented components, runtime hooks, data ownership, coordination and security boundaries.
- `DEVELOPMENT.md`: test commands, fixtures, evidence limits, contribution and release packaging workflow.
- `DESIGN.md`: planned behavior and decisions still awaiting implementation, clearly separate from shipped architecture.

No separate `TECHNICAL.md` is needed initially. Preserve meaningful constraints and local-only planning exclusions when moving existing content; fix links and avoid copying local ROADMAP/AGENTS history into public docs. This file starts the planned-design destination; migration of existing README content is scheduled, not completed here.

## Native source references

Reviewed [WordPress 6.6 Plugin_Upgrader](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/class-plugin-upgrader.php) for install options and [WP_Upgrader](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/class-wp-upgrader.php) for extraction/copy/cleanup ordering. Native overwrite-disabled installation and source selection alone do not provide the earlier raw archive validation or registry transaction this design requires. Installed source inspection and existing component signatures inform the proposed reuse; minimum-version runtime and full M5 behavior remain unverified.

## Implemented discovery boundary

`Release_Discovery` returns an immutable metadata pointer (canonical repository, selected release ID/tag/version, `Release_Asset`) or a fixed diagnostic. It performs no HTTP/cache/discovery/options/filesystem work; callers must retrieve a completed public scan first. It never invents an installed version or a main-file basename. A real0.0 release is eligible metadata. Empty scan is an explicit no-releases error, not an up-to-date state.

New-install ZIP names require exact lowercase `.zip`, a 1–100-byte ASCII root starting alphanumeric and continuing with letters/digits/dots/underscores/hyphens, no trailing dot or Windows device alias. Preserve case and never repair input. Plausible malformed ZIP names (including uppercase suffix/trailing whitespace) block discovery rather than being silently ignored. Selected declared size is at most50MiB. All listed assets require well-formed uploaded identity/endpoints, including supporting assets; duplicate IDs/names block selection. These stricter new-install discovery rules do not alter existing registered asset selection. Filename root is only an expectation for future archive inspection.

Run `php tests/install-release-discovery.php` plus release-asset/selection and composed metadata regressions after discovery changes. No real ZIP safety, extraction, installation, runtime compatibility, confirmation or new public-native evidence follows from this pure selector.


## Implemented package discovery boundary

`Installation\Package_Discovery::check($protected_local_zip, $release_discovery)` validates and discovers the exact basename without extracting or executing code. It returns an immutable result containing an immutable `Registration` identity and raw headers, or `WP_Error`. The result is not a saved registration, destination-conflict check or install permit. Callers must use the bounded downloader and retain the same protected stable bytes through all checks; metadata asset size/authenticated retrieval and later confirmation/staging ownership remain separate gates.

`Archive_Manifest::check_root`, `Zip_Inspector::with_root_entries` and `Zip_Contents::discovery_prefixes` share the existing strict raw-record/path/type/resource and actual payload validation internals. They omit only the not-yet-known main-file assertion. Public known-identity methods retain their `Registration` signatures and exact nonempty main-file requirement. Prefixes are returned only after all payloads, including non-PHP files, pass CRC/size/stream limits. The root comes from the selected ZIP filename and must match every entry exactly.

Exactly one root PHP file must declare a nonempty Plugin Name in the first8KiB. Hidden root PHP files are inspected conservatively for ambiguity but cannot be the discovered main: native `get_plugins()` skips dotfiles. Nested PHP names never establish the root entry point. Discovery then constructs the exact basename identity and runs the full `Packaged_Plugin` checks in a second bounded pass, including selected version, matching required Update URI, runtime requirements and dependency rejection. Each pass retains its existing limits/deadline (up to30seconds per payload pass); no persistent ZIP path or reusable approval is returned. Raw names/header values must be escaped in future views.

`php tests/install-package-discovery.php` tests real stored/deflated ZIPs, arbitrary visible main names, missing/ambiguous/hidden entry points, non-main CRC corruption, wrong/unsafe paths/types/collisions,64-prefix/8KiB bounds and existing identity/runtime gates. The full standalone suite plus native mixed-source and active-fatal rollback regressions passed after sharing internals. A read-only native public v1.0.1 download discovered the exact test-plugin basename, passed runtime checks and cleaned its temp without changing installed code/preferences. Minimum runtimes and real Multisite remain unverified; no new-plugin installation acceptance follows from discovery alone.


## Implemented destination preflight boundary

`Registry::check_new_registration($identity)` reads current storage, including orphan records, and reuses the existing repository/basename/directory conflict policy. It rejects reserved updater identity and exact existing records without installed-plugin prerequisites or mutation. It is availability information only; its caller owns fresh discovery, filesystem checks and later coordinated registration.

`Installation\Destination_Check::check($discovered_registration)` composes that availability check with fresh native installed-plugin keys and bounded local destination inspection. It refreshes plugin discovery without clearing native update offers, rejects any matching installed basename/directory regardless of registration or activation, and requires initialized direct WordPress filesystem access. The canonical, nonlinked plugin root must be writable and inspectable. At most5000 root entries are enumerated without following child links; any exact/case alias of the proposed slug rejects, including files, empty directories and dangling links. Root identity is checked again and the target's absence rechecked after listing.

No files/options/activation preferences are written and no target is reserved. Races outside cooperative ownership remain possible; repeat every gate under physical/registry leases immediately before an overwrite-disabled native installation. This component does not approve arbitrary `Registration` objects as safe packages; the future install flow must obtain identity through validated package discovery first.

`php tests/install-destination.php` covers real temporary filesystem conflicts/limits and registry/network-storage doubles. The full standalone suite passes. Native read-only inspection verified actual registry rejection and fail-closed root writability: the CLI user cannot write the real plugins root, even with a process-local direct filesystem instance. No permissions/configuration were changed; successful web-runtime installation and real Multisite remain unverified.
