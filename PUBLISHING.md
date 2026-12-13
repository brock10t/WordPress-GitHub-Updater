# Publish a compatible plugin release

This guide is for authors distributing plugins through 10T GitHub Updater. It describes the implemented package policy, not a guarantee that plugin code is safe. For site-administrator workflows, see the [User guide](USER-GUIDE.md). The updater’s v1.0.0 candidate remains under release review with [release-test gaps](DEVELOPMENT.md#verification-status-and-release-gaps).

## Keep the identities consistent

A repository, installed directory and main PHP filename are separate identities. For example:

| Item | Example |
| --- | --- |
| Public repository | `https://github.com/example/plugin-repository` |
| Installed directory | `example-plugin` |
| Main file | `example-plugin/main.php` |
| Uploaded asset | `example-plugin.zip` |
| Release tag | `v1.2.3` |
| Packaged Version | `1.2.3` |

Keep the directory and main filename unchanged across updates. Do not put a version in the asset filename or root directory. A new-install review discovers the main file, but an existing registration requires its exact installed basename. Do not include a second top-level PHP file declaring Plugin Name. Nested libraries must remain inside the same plugin root.

Use a plain lowercase slug such as `example-plugin` and ordinary portable filenames. The ZIP must contain exactly one plugin root:

```text
example-plugin.zip
└── example-plugin/
    ├── main.php
    ├── includes/
    │   └── library.php
    ├── assets/
    │   └── style.css
    └── README.md
```

A ZIP containing `main.php` at its root, an extra wrapper such as `build/example-plugin/`, multiple plugins or a GitHub-generated repository/tag folder is incompatible.

## Prepare the main headers and tag

Put the main headers in its first 8 KiB. For the example above:

```php
<?php
/**
 * Plugin Name: Example Plugin
 * Version: 1.2.3
 * Requires at least: 6.6
 * Requires PHP: 8.2
 * Update URI: https://github.com/example/plugin-repository
 */
```

The Update URI must identify the same public repository and route through a lowercase `github.com` hostname. Do not use `Update URI: false` for a plugin intended to update through this manager. The updater does not repair installed or packaged headers. New installations require a compatible header; pending registrations cannot install their first header correction automatically.

Use stable dotted numeric tags: `1.2`, `1.2.3` or `v1.2.3`. Only a lowercase optional `v` is stripped. At least two components are required; each component is zero or a nonzero-leading integer of at most nine digits, and the normalized version is at most 128 bytes. Labels such as `release-1.2.3`, uppercase `V`, leading zeros, whitespace, prerelease qualifiers and build metadata are unsupported. Prefer a plain numeric Version header and the matching `v`-prefixed release tag.

The packaged Version must compare numerically equal to the tag. Do not publish equivalent highest versions as separate stable releases: `1.2`, `v1.2.0` and `1.2.0.0` compare equally and can make selection ambiguous. The chosen update must be numerically newer than the installed Version. The updater selects by supported numeric version, not publication date or GitHub’s Latest label, and does not fall back to an older release when the selected release is invalid. Unsupported tags on older stable releases can also block selection; review the stable release history before promising compatibility. Release scanning is bounded and very large histories can produce an incomplete-scan error.

Declare accurate minimum PHP/WordPress versions. Missing minimums follow WordPress’s optional-header behavior and are not proof of compatibility. Nonempty minimums must use one to four plain numeric components, at most nine digits per component and 40 bytes total. Target sites must satisfy them and the updater’s own requirements. Nonempty Requires Plugins declarations are currently unsupported; do not remove a genuine dependency declaration merely to bypass the gate. Network-only status cannot change during a managed Multisite update, even for an inactive plugin.

## Build an uploaded ZIP asset

Build from the reviewed source corresponding to the intended tag, not an unrelated working-tree revision. Create a curated staging tree such as `build/example-plugin/` containing the main file and every runtime file, asset and license notice the plugin needs. Leave out Git metadata, credentials, local configuration, caches, old ZIPs, development dependencies and unrelated plugins. Build generated assets or bundled libraries before packaging if the plugin needs them at runtime; users should not need your build tools to activate it.

This minimal Python3 example packages that staging tree using stored entries, fixed ZIP timestamps and normal file permissions. Adapt the staging slug to your plugin. It writes a fresh file under `dist/` and refuses to overwrite an existing asset:

```python
from pathlib import Path
import hashlib
import stat
import zipfile

stage = Path("build/example-plugin")
if stage.is_symlink() or not stage.is_dir():
    raise SystemExit("Create the curated staging directory first.")
output = Path("dist") / (stage.name + ".zip")
output.parent.mkdir(parents=True, exist_ok=True)
created = False
try:
    with zipfile.ZipFile(output, "x", compression=zipfile.ZIP_STORED) as archive:
        created = True
        for path in sorted(stage.rglob("*")):
            if path.is_symlink():
                raise ValueError("Do not package symlinks.")
            if path.is_dir():
                continue
            info = path.stat()
            if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1:
                raise ValueError("Package ordinary, unlinked files only.")
            entry = zipfile.ZipInfo(stage.name + "/" + path.relative_to(stage).as_posix(),
                                    date_time=(1980, 1, 1, 0, 0, 0))
            entry.create_system = 3
            entry.external_attr = (stat.S_IFREG | 0o644) << 16
            archive.writestr(entry, path.read_bytes())
except BaseException:
    if created:
        output.unlink()
    raise
print(output, hashlib.sha256(output.read_bytes()).hexdigest())
```

This is a packaging example, not a substitute for inspection. It omits empty directories; if your runtime needs one, include it deliberately and validate the resulting archive. Keep `build/` and `dist/` out of the published payload. Inspect the ZIP’s actual paths and main headers, retain its SHA256 and test the same bytes you will upload.

### Package limits

| Check | Current limit/policy |
| --- | --- |
| Download and complete ZIP | At most 50 MiB; uploaded asset has a positive declared size matching actual bytes |
| Entries | At most 5,000; staged implicit directories also count toward the tree limit |
| Each expanded file / total expanded bytes | 20 MiB / 100 MiB |
| Path / depth | 240 bytes / 20 components, including the root |
| Compression | Stored or deflated only; per-entry expansion ratio at most 100 |
| Root PHP header inspection | At most 64 root PHP files, first 8 KiB each |
| Format | Classic single-disk ZIP; no ZIP64, encryption, symlinks, special files or unsupported ZIP attributes/extras |
| Names | Portable ASCII components; no traversal, backslashes, encoded paths, device aliases, case collisions, duplicate entries or file/directory conflicts |

Prefer simple file names and conservative ZIP settings. A tiny compressed asset can still fail expanded-size/ratio checks. Ordinary ZIP signatures or a successful extraction do not replace whole-archive consistency, CRC, identity, runtime and staged-content validation.

For discovery from a repository URL, publish one unambiguous portable `plugin-directory.zip` asset. Non-ZIP supporting assets can be present, but malformed or ambiguous asset metadata can block inspection. For installed updates, the exact registered `plugin-directory.zip` is required. Publishing a single plugin ZIP serves both flows. Do not add multiple platform/plugin/version ZIP variants and expect the manager to guess.

## Publish on GitHub

Perform these actions in the public repository only when the release and package are ready:

1. Open **Releases → Draft a new release**.
2. Select the intended version tag. Confirm that its source is the commit used to build the asset; if creating a tag, choose the intended target.
3. Add release notes and attach the tested `example-plugin.zip` as an uploaded binary asset. Finish the upload before publishing.
4. Leave the prerelease option off for a release intended for this updater. A saved draft is not eligible.
5. Review the tag and asset, then choose **Publish release** when you intend to make it available.

GitHub’s current UI and immutable-release behavior are described in its [release-management documentation](https://docs.github.com/en/repositories/releasing-projects-on-github/managing-releases-in-a-repository). For immutable releases, attach the complete asset while the release is a draft. This guide’s build examples do not create tags, push source, upload assets or publish releases.

GitHub-generated **Source code (zip/tar.gz)** downloads do not replace the separately uploaded plugin ZIP. A tag without a published stable release and uploaded asset is insufficient. Keep the repository and asset publicly accessible without authentication.

Publish a new higher version for corrections rather than silently changing bytes under an existing reviewed release. If you change an asset after a user inspects it, confirmation can reject the changed identity or hash. Republishing the same numeric version does not create an upgrade for users already on that version.

## Verify the published release

Download the uploaded asset itself and compare its SHA256 with the tested build. On a disposable installation:

- Inspect the public repository through **Install from GitHub**. Verify the version, destination, main basename and asset, then confirm installation and registration. Check that it remains inactive until separately activated.
- Register a trusted older installed version with the same directory/main/Update URI. Use **Check now**, let native WordPress offers refresh, and test the update to the new release. Confirm runtime behavior and preserved activation/automatic-update choices.
- Test the PHP/WordPress versions and single-site/Multisite contexts you claim to support, including automatic updates and recovery where applicable. A matching header or a successful inspection does not establish those behaviors.

Metadata success is normally cached for 12 hours and server cooldowns survive forced checks. Respect retry guidance; the updater does not promise instant propagation or an offer merely because a release is marked Latest. Keep old/new artifacts and the evidence for your supported workflows. No publication or live GitHub verification was performed merely by writing this guide.

## Building 10T GitHub Updater itself

This repository has its own strict deterministic builder. Do not use its hardcoded directory/inventory as a universal builder for other plugins:

```sh
python3 tools/build-release.py --output /absolute/existing-release-directory/wordpress-github-updater.zip
```

Run from a clean, reviewed Git checkout. The output parent must already exist, the asset must not exist, and the output must be outside the checkout. All required public docs and runtime PHP must be tracked. The builder includes the bootstrap, every tracked `includes/*.php` recursively, required public Markdown files and an optional tracked license file. It rejects missing/untracked runtime files and unsafe input types. Local ROADMAP/AGENTS, Git metadata, tests, tools and dependency-development files are excluded. `--allow-dirty` creates a development review artifact; it does not approve publication and still requires tracked inputs.

Use the updater’s actual [brock10t/WordPress-GitHub-Updater](https://github.com/brock10t/WordPress-GitHub-Updater) repository, configured identity and exact `wordpress-github-updater.zip` filename. The managed test repository is a different plugin. Review the remaining [release gaps](DEVELOPMENT.md#verification-status-and-release-gaps), license status and final version/tag consistency before an actual release; these instructions do not authorize or certify v1.0.0 publication.
