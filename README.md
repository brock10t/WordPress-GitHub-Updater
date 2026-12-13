# 10T GitHub Updater

Register, install and update WordPress plugins from public GitHub Releases using WordPress’s normal update controls. Register an existing plugin explicitly, or review and confirm a new GitHub installation to register it automatically. Activation remains a separate choice.

## Requirements

WordPress 6.6+, 64-bit PHP 8.2+ (streaming zlib is required for deflated ZIPs), direct WordPress filesystem access, and a stable MySQL/MariaDB connection supporting advisory locks. No production Composer installation or third-party plugin dependency is required. On Multisite, network activation and Network Admin management are required.

## Get started

1. Upload the updater ZIP through WordPress’s **Upload Plugin** screen, or place its directory at `wp-content/plugins/wordpress-github-updater/`.
2. Activate **10T GitHub Updater**; use **Network Activate** on Multisite.
3. To manage an installed plugin, open **Plugins → GitHub Updater**, select its exact installed identity, enter its public repository root URL and choose **Register plugin**. Its main file needs a matching `Update URI` header.
4. To add a plugin, open **Plugins → Install from GitHub**, enter its repository URL and choose **Inspect repository**. Review the package, then choose **Install and register**. Activate separately if desired.
5. Use WordPress’s Plugins/Updates screens for manual or bulk updates and its native automatic-update controls to opt in or out. **Check now** refreshes metadata for a registered plugin; it does not update code.

On Multisite, use these screens under **Network Admin → Plugins**. Removing a registration leaves installed files, activation and automatic-update choices alone.

Only public repositories and directory-based plugins with compatible stable releases and uploaded plugin ZIP assets are supported. Private repositories, themes, standalone PHP plugins, source-code archives and packages declaring plugin dependencies are unsupported. Trust the publisher before installing or updating; package validation does not establish code safety.

## Documentation

- [User guide](USER-GUIDE.md): registration, pending entries, installation reviews, updates, Multisite and troubleshooting.
- [Publishing guide](PUBLISHING.md): compatible headers, tags, ZIP assets and release verification.
- [Architecture](ARCHITECTURE.md): components, package rules and security boundaries.
- [Development](DEVELOPMENT.md): verification coverage, release gaps, tests and build tooling.
- [Design](DESIGN.md): installation design and implementation history.

This v1.0.0 candidate is not yet release-certified. Native integration checks have passed within the scopes recorded in Development; broader browser, live HTTP health and Multisite update/rollback checks remain open before release certification.
