# Installation design

This document records the completed M5 design and broader verification gaps. Repository URL inspection, escaped review, confirmed native installation/registration and a separate native activation link are implemented. Existing update gates remain unchanged. Isolated native administration tests pass, and the user reports successful public URL installation, review, registration and separate activation in a browser. Negative acceptance now passes isolated native and offline tests. Native minimum/current runtime and Multisite administration/installation checks now pass within the recorded scopes; browser interaction and successful Multisite update/rollback checks remain open. See [current verification coverage](DEVELOPMENT.md#verification-status-and-release-gaps). See [implemented administration](ARCHITECTURE.md#installation-administration).

## Scope and user flow

V1 accepts a public `https://github.com/owner/repository` URL. It installs one directory-based plugin from a stable published release with an uploaded ZIP, then registers its exact installed basename. Repository, ZIP directory and main PHP filename are separate identities. Source archives, private repositories, themes, monorepo packages and overwriting existing directories are outside this flow.

The administration flow is:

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

Use a cryptographically random token and native action nonce. Neither the nonce nor a submitted basename/package URL is an approval record. Confirmation reads the server record, verifies actor/session/context/expiry, and consumes it once under coordination; replay or uncertain consumption requires a fresh review. Preview state writes must participate in that same short registry coordination scope so replacing a pending review cannot race confirmation. Refresh backing cache state before the locked read/consume, as with existing registry/cache operations. The unhooked [review record model](ARCHITECTURE.md#installation-review-record) now implements typed identity, token hashing, expiry and actor/context binding only. [Locked backing storage and consumption](ARCHITECTURE.md#installation-review-storage) are now implemented and tested as separate unhooked primitives. The unhooked [review service](ARCHITECTURE.md#composed-installation-review-checks) now composes capability/nonce checks and protected inspection/confirmation validation. HTTP handlers and mutation-time native installation revalidation remain pending.

Redownload after confirmation and compare the exact protected ZIP SHA-256 as well as selected release/asset/registration fields. Republished or changed assets require review again even when tag, ID and size are unchanged. Respect server cooldowns during forced retrieval; confirmation never overrides them. Repeat destination and compatibility checks immediately before mutation. No locks span human review time.

## Destination, coordination and registration

Require native `install_plugins` and `update_plugins` capabilities; Multisite additionally requires the established Network Admin and network-management capabilities. Existing administrator-only context/POST/scalar/unslashing/nonce/escaping/fixed-local-redirect conventions apply to every submission. Caller capability checks are independent of library validation. Real Multisite verification remains required.

Before installation and again at mutation, reject:

- Any existing target directory, file, symlink or case alias, including an empty directory or unregistered installation. Never offer an overwrite shortcut.
- Existing repository/basename/directory registration conflicts, orphan records and ambiguous installed entry points.
- The updater's reserved identity, unsafe/aliased plugin roots, incompatible requirements, or unavailable filesystem/coordination.

Retain the current initialized direct-filesystem, canonical-path and stable-primary-DB restrictions initially. Acquire the physical plugin-root lease first, then the registry lease, and hold both across protected validation, private staging, native copying, installed verification, registration and cleanup. Registry mutations must remain owned by `Registry`; do not save raw `Option_Storage` snapshots or recursively reacquire `Registry_Lock` through public `register()` while it is already held.

A [Registry-owned completion scope](ARCHITECTURE.md#registry-owned-installation-completion-scope) now implements the coordination API, without native installation: authorize and acquire its lease, invoke the bounded installation callback, then call its existing private strict registration checks without another lock acquisition. The operation must account for verification/cleanup and uncertain storage outcomes before releasing scopes. The implemented callback API requires physical ownership and an expiring strict completion operation; the separate native session now implements copying/verification/conservative owned cleanup under that scope. Administration now uses that session; this is not permission to bypass mutation ownership.

Native session approval must be separately bound to new-install phase, exact fresh upgrader instance, protected ZIP, private working/source paths and absent target. Use native install/copy with overwrite disabled; never grant an installed-update token to a new install. Existing upload/install routes do not protect raw extraction early enough for this purpose. Reuse staged payload fingerprints and recheck before native copying; verify the newly created tree and exact main-file discovery afterward without executing plugin PHP.

## Failure and recovery

Filesystem copying and option persistence cannot be one atomic transaction. A nonce, advisory lock or native success result cannot promise crash-safe installation.

Before mutation, failure leaves no destination or registry record. After a partial copy or failed registration, cleanup may remove only the directory created by this operation, while ownership and original identity/content observations still justify doing so. Never recursively delete an unrelated or changed target. Registry readback must distinguish confirmed unsaved state from a save which succeeded before an error; do not delete files underneath a possibly valid saved registration.

If ownership is lost, state cannot be established or cleanup fails, report incomplete/uncertain completion and retain diagnostic identity for inspection. Do not claim rollback, retry blindly, register partial code or activate anything. Routine cleanup/registration outcomes and connection-loss/interruption handling need explicit tests; cross-request recovery remains manual inspection of the registry, Plugins screen and retained target before a new review; no automatic crash recovery is promised.

## Implementation checkpoints

| Order | Checkpoint | Required evidence before proceeding |
| --- | --- | --- |
| 1 | Pure new-install release/asset discovery | Numeric selection without installed state, malformed/ambiguous assets, no fallback; existing metadata regressions |
| 2 | Unknown main-file package discovery (read-only component implemented) | Real malicious ZIPs, bounded full integrity, exact single entry point, no extraction; installed-update regressions |
| 3 | Read-only destination/registry preflight | Existing/aliased/orphan/duplicate identities rejected without mutation |
| 4 | Preview and bound single-use confirmation | Capabilities/nonces/context, safe views, expiry/replay/change/cooldown races, no persistent ZIP paths |
| 5 | Native installation and registry-owned completion | Absent-target binding, staged/installed hashes, registration failure/uncertainty and owned cleanup |
| 6 | Separate activation and composed acceptance | Native activation choice, offline failures, disposable native single-site/Multisite installation |

The positive M5 URL-installation, automatic-registration and explicit-activation acceptance criteria now have user-reported public browser evidence. Negative acceptance now passes the22-case native matrix and supporting offline gates. Components for checkpoints1–5 and the separate activation offer are implemented; API contracts live in [Architecture](ARCHITECTURE.md#new-install-release-discovery). The [administration adapter](ARCHITECTURE.md#installation-administration) now wires preview and [native installation](ARCHITECTURE.md#confirmed-native-new-install-session). Offline boundaries and isolated native copying/registration/redirect/notices/link rendering pass; the user has since verified public installation and explicit activation through the browser; broader browser negative/accessibility interactions, real Multisite and minimum-runtime checks remain open.

## Documentation checkpoint

Keep README focused on purpose, requirements, supported behavior, setup and usage. The M5 design/preview documentation split is complete. Keep this ownership when extending documentation:

- `ARCHITECTURE.md`: implemented components, runtime hooks, data ownership, coordination and security boundaries.
- `DEVELOPMENT.md`: test commands, fixtures, evidence limits, contribution and release packaging workflow.
- `DESIGN.md`: planned behavior and decisions still awaiting implementation, clearly separate from shipped architecture.

No separate `TECHNICAL.md` is needed initially. Preserve meaningful constraints and local-only planning exclusions when moving existing content; fix links and avoid copying local ROADMAP/AGENTS history into public docs. This file starts the planned-design destination; existing README content has now moved into the linked architecture and development documents.

## Native source references

Reviewed [WordPress 6.6 Plugin_Upgrader](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/class-plugin-upgrader.php) for install options and [WP_Upgrader](https://raw.githubusercontent.com/WordPress/WordPress/6.6/wp-admin/includes/class-wp-upgrader.php) for extraction/copy/cleanup ordering. Native overwrite-disabled installation and source selection alone do not provide the earlier raw archive validation or registry transaction this design requires. Installed source inspection and existing component signatures inform the proposed reuse; minimum-version runtime remains unverified; M5 acceptance is complete under the documented user-reported public browser and isolated native/offline scope.

## Implemented discovery boundary

See [the implemented component](ARCHITECTURE.md#new-install-release-discovery) for its API, constraints and verification boundary.

## Implemented package discovery boundary

See [the implemented component](ARCHITECTURE.md#new-install-package-discovery) for its API, constraints and verification boundary.

## Implemented destination preflight boundary

See [the implemented component](ARCHITECTURE.md#new-install-destination-preflight) for its API, constraints and verification boundary.


## Acceptance checkpoint

M5 is complete under the evidence boundaries in [Development](DEVELOPMENT.md#final-new-install-negative-acceptance). Public browser success is user-reported; duplicate, corrupt package and failure/registration acceptance combines real native isolated copying/options/locks with mocked HTTP and offline malicious ZIP/identity/runtime tests. M6 administration and real Multisite work is next. Completion does not certify broader runtimes, browser negative/accessibility interactions, crash recovery or the full release matrix.
