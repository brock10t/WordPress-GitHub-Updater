# 10T GitHub Updater

Manage updates for explicitly registered WordPress plugins hosted in public GitHub repositories. The plugin uses WordPress's normal manual, bulk and automatic-update paths with strict release and ZIP validation. Removing a registration leaves the installed plugin and its activation state alone.

## Requirements

- WordPress 6.6+ and PHP 8.2+. ZIP validation requires 64-bit PHP; deflated ZIPs require streaming zlib functions.
- Direct WordPress filesystem access for installation and updates and a stable MySQL/MariaDB connection supporting advisory locks.
- On Multisite, network activation and Network Admin management.

No mandatory third-party dependencies or production Composer installation. Multisite activation and Network Admin management have native integration coverage; Multisite update/rollback coverage and broader browser interactions still need release testing; see [verification coverage](DEVELOPMENT.md#verification-status-and-release-gaps).

## Setup

1. Place the plugin in `wp-content/plugins/wordpress-github-updater/`, or upload a correctly packaged ZIP using WordPress's plugin upload screen.
2. Activate **10T GitHub Updater**. On Multisite, use **Network Activate**.
3. Open **Plugins → GitHub Updater**, or **Network Admin → Plugins → GitHub Updater** on Multisite.

## Register an installed plugin

1. Select its displayed name and exact plugin basename.
2. Enter its public repository root URL, such as `https://github.com/example/plugin-repository`.
3. Select **Register plugin**.

The managed plugin must be installed in its own directory. Standalone PHP plugins, shared plugin directories and conflicting registrations are rejected. The repository name can differ from the installed directory or main filename.

The plugin's main file needs a matching header with a lowercase `github.com` hostname:

```php
Update URI: https://github.com/example/plugin-repository
```

The pending-registration checkbox is unchecked by default. Use it only to save an association while its author adds a missing Update URI. Pending entries receive no updates until their headers are compatible. Explicitly disabled, invalid or conflicting headers must be corrected before registration; this updater never edits source to repair them. Registration alone does not confirm public existence or release availability.

The registry table distinguishes installed plugins from retained registrations whose plugin is missing, and shows the installed version, exact basename, repository link, header/conflict diagnostics and cached update information. Unavailable registration choices explain standalone-file, shared-directory or existing-registration restrictions. **Remove registration** removes only the association, including an orphaned record. It does not uninstall or deactivate the plugin. Registry changes clear WordPress’s cached update offers so core can rebuild them. If clearing fails, refresh before retrying: the registry change may already be saved. To change a repository, remove the registration and register the installed plugin again. Use **Manage installed plugins** for WordPress’s normal controls or **Install from GitHub** to add a new plugin; links appear when permitted.

Update information uses current installed headers and unexpired GitHub metadata already cached by normal checks. The table itself does not contact GitHub; WordPress may run its own native checks. Missing, expired or corrupt data is shown as **No current cached check**, rather than “no update.” Use **Check now** on a registered row to refresh that repository’s metadata. Recorded GitHub cooldowns still apply. The action clears WordPress’s plugin-update cache; open **Plugins** to let core refresh update offers. It does not install or update code. Cached newer versions still require package validation during updating; errors show safe guidance and any retry deadline.

## Use WordPress updates

Ready registrations participate in WordPress's normal update checks. Use **Update now** on the Plugins screen or bulk updating on the WordPress Updates screen. Use WordPress's native automatic-update controls to opt in or out. Existing activation and automatic-update choices are preserved.

Routine successful release metadata is cached for 12 hours. Failures back off, and server cooldowns are respected. Use **Check now** on the GitHub Updater screen to refresh a registered repository; it respects recorded server cooldowns. An absent offer alone does not prove a successful check.

Updates require a supported stable numeric release tag and an uploaded `installed-directory.zip` asset containing that exact plugin directory and main file. The packaged Version must match the tag, and the packaged Update URI must match the registered repository. Prereleases, source archives and packages requiring unsupported dependencies are rejected. See [package rules](ARCHITECTURE.md#packaged-plugin-identity-and-requirements) for details.

Packages are checked again during upgrading. Existing foreign staging contents, unsafe paths, incompatible requirements or destination conflicts stop the update. FTP/SSH filesystem transports are not supported by the current replacement gate. If an operation reports uncertain completion or retained backups, inspect its outcome before retrying. Repository identity and HTTPS do not establish that plugin code is safe.

## Install from GitHub

Open **Plugins → Install from GitHub** (Network Admin on Multisite), enter a public repository URL and select **Inspect repository**. Review the discovered plugin, version and destination, then select **Install and register**. Reviews expire after 15 minutes; installation downloads and validates the package again. Existing directories are never overwritten.

A successful installation stays inactive. Use the separate **Activate plugin** link when ready. Only install code you trust. If completion is uncertain, inspect the registry, Plugins screen and retained destination before retrying with a new review.

If a management form expires or cannot be verified, refresh the page and use the new form. Forms are specific to the current site or network and login session.

## Current scope

Public URL installation, review, registration and separate activation have user-reported browser verification. Minimum/current runtime checks pass in isolated containers. Broader browser checks and Multisite updates/rollback remain release-test gaps. The updater’s own repository is [brock10t/WordPress-GitHub-Updater](https://github.com/brock10t/WordPress-GitHub-Updater). Its built-in identity is wired into native update checks and the guarded update path without a manual registration. Release packaging, native self-replacement, fresh post-update loading and failed-release recovery have isolated verification; broader release testing remains. Private repositories and themes remain unsupported.

## Documentation

- [Architecture](ARCHITECTURE.md): implemented components, hooks, storage and security constraints.
- [Development](DEVELOPMENT.md): test commands, native fixtures, verification limits and release packaging.
- [Design](DESIGN.md): planned installation flow and its implemented prerequisites.
