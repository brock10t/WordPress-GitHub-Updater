<?php
/**
 * Read-only new-install registry and destination conflict preflight.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

use TenT\GitHubUpdater\Registry\Installed_Plugins;
use TenT\GitHubUpdater\Registry\Registration;
use TenT\GitHubUpdater\Registry\Registry;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Absence observation only; no lock, reservation, package validation or install permit. */
final class Destination_Check {
	public const MAX_ROOT_ENTRIES = 5000;

	/**
	 * Initialize destination check state and concrete dependencies.
	 *
	 * @param Registry          $registry Registry for the current operation.
	 * @param Installed_Plugins $installed Installed-plugin discovery or installed-tree selection.
	 */
	public function __construct(
		private readonly Registry $registry = new Registry(),
		private readonly Installed_Plugins $installed = new Installed_Plugins()
	) {}

	/**
	 * Accept an exact discovered identity, never normalize it into another target.
	 * Future consumer must repeat inside physical/registry ownership and use an
	 * overwrite-disabled native install. This method writes no files or options.
	 *
	 * @param Registration $candidate Selected immutable release metadata.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	public function check( Registration $candidate ): true|WP_Error {
		$available = $this->registry->check_new_registration( $candidate );
		if ( $available instanceof WP_Error ) {
			return $available;
		}
		if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
		foreach ( $this->installed->all() as $basename => $headers ) {
			if ( strtolower( $basename ) === strtolower( $candidate->plugin_basename ) || strtolower( dirname( $basename ) ) === strtolower( $candidate->plugin_slug ) ) {
				return $this->error( 'installed', __( 'An installed plugin already uses this directory or identity. New installation cannot replace it.', 'wordpress-github-updater' ) );
			}
		}
		return $this->absent( $candidate->plugin_slug );
	}

	/**
	 * Bounded root listing rejects exact/case aliases of every node type without following them.
	 *
	 * @param string $slug Slug for the current operation.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	private function absent( string $slug ): true|WP_Error {
		global $wp_filesystem;
		if ( ! ( $wp_filesystem instanceof \WP_Filesystem_Direct ) || ! isset( $wp_filesystem->method ) || 'direct' !== $wp_filesystem->method ) {
			return $this->error( 'filesystem', __( 'Installation preflight requires an initialized direct WordPress filesystem connection.', 'wordpress-github-updater' ) );
		}
		$root = rtrim( WP_PLUGIN_DIR, '/' );
		clearstatcache();
		$before = @lstat( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races.
		if ( false === $before || 0040000 !== ( $before['mode'] & 0170000 ) || is_link( $root ) || realpath( $root ) !== $root || ! is_writable( $root ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- The direct-filesystem gate checks the same canonical local destination used for native replacement.
			return $this->unsafe();
		}
		$directory = @opendir( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races.
		if ( false === $directory ) {
			return $this->unsafe();
		}
		$count = 0;
		try {
			while ( false !== ( $name = readdir( $directory ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Bind each observed read exactly once beside its fail-closed loop predicate.
				if ( '.' === $name || '..' === $name ) {
					continue;
				}
				if ( ++$count > self::MAX_ROOT_ENTRIES ) {
					return $this->unsafe();
				}
				if ( strtolower( $name ) === strtolower( $slug ) ) {
					return $this->error( 'exists', __( 'The destination already exists, including a possible case alias. Existing files and empty directories are never overwritten.', 'wordpress-github-updater' ) );
				}
			}
		} finally {
			closedir( $directory );
		}
		clearstatcache();
		$after = @lstat( $root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races.
		if ( false === $after || $after['dev'] !== $before['dev'] || $after['ino'] !== $before['ino'] || $after['mode'] !== $before['mode'] || realpath( $root ) !== $root ) {
			return $this->unsafe();
		}
		// Recheck the exact path after listing, including dangling links.
		if ( file_exists( $root . '/' . $slug ) || is_link( $root . '/' . $slug ) ) {
			return $this->error( 'exists', __( 'The destination was created during inspection. Refresh before installing.', 'wordpress-github-updater' ) );
		}
		return true;
	}

	/**
	 * Create the fixed unsafe-destination diagnostic.
	 *
	 * @return WP_Error Validated result or operation outcome.
	 */
	private function unsafe(): WP_Error {
		return $this->error( 'root', __( 'The plugin root is not safely inspectable, writable and canonical, changed during inspection or exceeds supported inspection limits.', 'wordpress-github-updater' ) );
	}

	/**
	 * Create a fixed local error without exposing untrusted diagnostics.
	 *
	 * @param string $code Fixed local diagnostic suffix.
	 * @param string $message Fixed local message to present.
	 * @return WP_Error Validated result or operation outcome.
	 */
	private function error( string $code, string $message ): WP_Error {
		return new WP_Error( 'github_updater_install_destination_' . $code, $message );
	}
}
