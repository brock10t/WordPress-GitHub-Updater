# User guide

10T GitHub Updater manages public-GitHub plugins through WordPress’s native update system. It does not scan repositories and enroll plugins automatically. Register an existing plugin explicitly, or inspect and confirm a new installation from its public repository URL.

This guide describes the implemented v1.0.0 candidate, which remains under release review. See [verification coverage](DEVELOPMENT.md#verification-status-and-release-gaps) for remaining release checks.

## Requirements and installation

Use WordPress 6.6 or newer and 64-bit PHP 8.2 or newer. Deflated ZIP packages require streaming zlib support. Installation and replacement require direct WordPress filesystem access and writable plugin/staging/temporary locations. FTP and SSH filesystem transports are unsupported. A stable MySQL/MariaDB connection must support advisory locks. If those requirements are unavailable, ask the site/server administrator to review the configuration.

No production Composer setup or additional WordPress plugin is required.

1. Upload a correctly packaged updater ZIP through WordPress’s **Upload Plugin** screen, or place its files in `wp-content/plugins/wordpress-github-updater/`.
2. Activate **10T GitHub Updater**. On Multisite, use **Network Activate**.
3. Open **Plugins → GitHub Updater**. On Multisite, use **Network Admin → Plugins → GitHub Updater**.

Management requires permission to update plugins; installing also requires permission to install them. Multisite management additionally requires network plugin permissions and Network Admin context. A site administrator cannot use the network manager merely by opening its URL.

Use your normal backup and recovery arrangements before changing plugin code. A public repository and a valid package do not establish that its PHP code is safe.

## Register an existing plugin

1. On **GitHub Updater**, select the installed plugin. Check its displayed basename, such as `example-plugin/main.php`, so you select the intended installation.
2. Enter the public repository root URL, for example `https://github.com/example/plugin-repository`. Do not paste a release, branch, issue or asset URL.
3. Choose **Register plugin**, then read its header/status information.

The repository name can differ from both the installed directory and main filename. The updater keeps that exact installed identity. A supported plugin has its own directory and a single top-level plugin entry point. Standalone PHP files, shared plugin directories, duplicate repository assignments and conflicting identities are rejected. Existing associations cannot be overwritten; remove one explicitly before changing its repository.

The installed main file needs a matching header whose hostname is lowercase `github.com`:

```php
Update URI: https://github.com/example/plugin-repository
```

Ask the plugin author for a compatible installed version if the header is absent, disabled or incorrect. The updater does not edit source to repair it. Registration alone does not establish that the repository exists publicly, has a release, or contains safe code. Registration does not activate the plugin or enable automatic updates.

### Pending registrations

The option to save a pending registration is unchecked by default. Check it only when you deliberately want to retain an association whose installed Update URI is missing. Pending entries receive no GitHub updates until the installed header becomes compatible.

This exception applies only to a missing header. `Update URI: false`, invalid URLs, repository mismatches and an incompatible hostname still reject registration. Provide a compatible installed version through your normal trusted installation method; a pending entry cannot deliver its own first update while its header is missing.

### Remove or change a registration

Choose **Remove registration** on the relevant row. This removes the association without deleting files, deactivating the plugin or changing its native automatic-update choice. To change repositories, remove the association and register the installed plugin again with a compatible header.

If files have been removed, the registration remains as an orphaned entry and can still be removed explicitly. Removing a registration is separate from uninstalling a plugin through WordPress.

A registration change normally clears WordPress’s cached update offers. If cache clearing fails after a save, the association may already have changed: refresh the page and inspect the result before resubmitting.

## Read status and check for updates

The registry table shows installed identity/version, repository, header/conflict diagnostics and any current cached check. It reads cached GitHub information; displaying the table does not itself force a repository request. WordPress may perform its own normal update checks.

| Result | What to do |
| --- | --- |
| **No current cached check** | The result is unknown or expired. Choose **Check now** if you want a fresh check. |
| A newer version in cached metadata | Open WordPress’s Plugins screen for the native update offer. The package is validated again during updating. |
| A completed check with no newer release | No supported newer version was selected by that check. |
| No stable published releases | Ask the publisher for a stable release with an uploaded WordPress-ready ZIP. A tag or source archive alone is insufficient. |
| Header, identity or conflict error | Resolve the stated installed-plugin/repository problem before expecting an update. |
| Transport/API error or retry deadline | Follow the displayed guidance. Wait until a server cooldown expires before checking again. |

Choose **Check now** on a registered row to refresh that repository’s metadata. It respects recorded server cooldowns and clears WordPress’s plugin-update cache so core can rebuild offers. Open **Plugins** afterward. It does not install or replace code.

Successful metadata is normally cached for 12 hours; failures back off. An absent update offer is not proof of a successful check, and old cached version information is not permission to install a package.

## Install a new plugin from GitHub

1. Open **Plugins → Install from GitHub**, or its Network Admin equivalent.
2. Enter a public repository root URL and choose **Inspect repository**.
3. Review the discovered plugin name/version, repository, exact basename, destination directory, ZIP asset, download size and declared PHP/WordPress requirements.
4. If these identify the plugin you intend to trust, choose **Install and register**.
5. After successful installation, use the separate native **Activate plugin** link or WordPress’s Plugins screen if you want it active. On Multisite the separate link is **Network activate plugin**.

Inspection downloads and validates the selected package but does not install, activate or register it. Confirmation downloads and checks it again; the inspected identity and bytes must still match. New installations require a compatible Update URI and cannot be pending registrations.

Reviews expire after 15 minutes and belong to the current user/session and site or network. Inspecting again can replace an earlier review. Confirmation consumes the review; after an expired, changed or failed confirmation, inspect again for a new review. First inspect any reported retained destination or uncertain outcome rather than immediately retrying.

The destination must be absent. Existing plugins, files, empty directories and case aliases are not overwritten by this installation flow. Use existing-plugin registration for code already installed. Installation registers the new plugin only after the strict checks; it never activates it automatically.

## Manual, bulk and automatic updates

Ready registrations participate in normal WordPress update checks. Use the Plugins screen’s native update controls or WordPress’s bulk-update controls. Use native automatic-update controls to enable or disable automatic updates for each plugin. Registering a plugin does not change those choices.

Supported releases are stable published releases with numeric tags such as `1.2.0` or `v1.2.0` and uploaded `installed-directory.zip` assets. The ZIP must contain that exact plugin directory/main file, a compatible Version/Update URI and supported runtime requirements. Prereleases, branches and GitHub-generated source archives are not update packages. An unsupported or ambiguous release can block selection; the updater does not silently choose an older package instead. See the [publishing guide](PUBLISHING.md) for author-facing package and release instructions.

Before replacement, the updater rechecks current identity, installed version, release, protected ZIP and staged files. Unsafe paths, malformed archives, incompatible requirements, unsupported plugin dependencies and destination conflicts stop the operation. Activation and automatic-update choices are preserved by the supported paths.

### Updating 10T GitHub Updater itself

The updater’s repository is configured as [brock10t/WordPress-GitHub-Updater](https://github.com/brock10t/WordPress-GitHub-Updater). Its own updates use the native update controls and package gates through a built-in identity. Do not add it manually to the registry or point it at the separate managed test repository. Its automatic updates remain subject to WordPress’s native opt-in and policy controls.

## Multisite

Network-activate the updater and manage it in Network Admin. Sites within a network share one registry; separate networks have separate registries. Plugin files are shared, so replacement affects sites using those files. Registration and installation do not change managed plugins’ existing site/network activation choices. New installations offer separate network activation afterward.

A release that changes whether an existing plugin is network-only is rejected, including when it is inactive. Treat this as a plugin-author/migration issue rather than bypassing the update checks.

Network activation, shared-registry administration and native installation have test evidence. Successful Multisite updates/automatic/bulk/rollback and self-replacement remain release-test gaps; see Development before relying on those workflows for a release deployment.

## Troubleshooting and recovery

| Symptom | Next step |
| --- | --- |
| Updater activation fails or shows requirements | Check PHP/WordPress versions. On Multisite use Network Activate. |
| Management controls are missing or forbidden | Use the correct site/Network Admin context and an account with plugin-management capabilities. |
| Form expired or could not be verified | Refresh the page and use a new form in the same login/session and site or network. |
| Inspection reports no stable release | Verify that the publisher uploaded a compatible ZIP to a stable published release. A repository tag alone is insufficient. |
| Generic inspection failure | Check repository visibility, release ZIP layout, headers/runtime requirements and direct filesystem access. No plugin was installed by inspection. |
| Filesystem or destination error | Ask the administrator to check direct filesystem access, writable/canonical paths and existing/conflicting destinations. FTP/SSH fallback is unavailable. |
| API denial, timeout or unavailable response | Verify the repository URL/public access and server connectivity. Respect any displayed retry deadline. |
| Update never appears | Read the registration’s status, choose Check now, then let WordPress rebuild offers. Check pending headers, supported version/tag and package availability. |
| Database lock is unavailable or busy | Wait if another operation is running. For persistent errors, ask the server administrator to check stable database connectivity and advisory-lock support. |
| Installation/update reports uncertain completion, saved-change failure or retained files/backups | Refresh the registry and Plugins screen and inspect the actual installed version/state before retrying. Keep retained files/backups until their ownership and recovery value are understood. If needed, ask the administrator to use the site’s normal recovery process. |

The updater reports failures conservatively; do not assume every failed operation left no files or rolled back successfully. Inspection and a completed installation/update have different effects. Do not bypass validation or delete a retained destination merely to make a retry succeed.

## Deactivation and removal

Deactivating the updater stops its integration on subsequent requests. Managed plugins remain installed and keep their native activation and automatic-update choices. Use **Remove registration** for associations you no longer want and WordPress’s normal plugin controls to deactivate or delete plugin code separately. There is currently no uninstall data-cleanup routine for the updater’s saved data.
