<?php
/**
 * Explicit metadata refresh and native update-cache invalidation.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Admin;

use TenT\GitHubUpdater\GitHub\Release_Check;
use TenT\GitHubUpdater\Registry\Installed_Plugins;
use TenT\GitHubUpdater\Registry\Registry;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Internal operation; the HTTP adapter additionally owns the basename-bound nonce. */
final class Manual_Check {
	/**
	 * Initialize manual check state and concrete dependencies.
	 *
	 * @param Registry          $registry Registry for the current operation.
	 * @param Installed_Plugins $installed Installed-plugin discovery or installed-tree selection.
	 * @param Release_Check     $releases Releases for the current operation.
	 */
	public function __construct(
		private readonly Registry $registry = new Registry(),
		private readonly Installed_Plugins $installed = new Installed_Plugins(),
		private readonly Release_Check $releases = new Release_Check()
	) {}

	/**
	 * No package downloads, registry writes or synchronous checks of other providers.
	 *
	 * @param string $basename Exact installed plugin basename.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	public function run( string $basename ): true|WP_Error {
		if ( ! $this->allowed() ) {
			return $this->error( 'forbidden' );
		}
		$scope  = $this->scope();
		$record = $this->registry->get( $basename );
		if ( $record instanceof WP_Error ) {
			return $record;
		}
		if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
		$before = $this->installed->get( $basename );
		$ready  = $this->registry->check_update_uri( $basename );
		try {
			$result = $ready instanceof WP_Error ? $ready : $this->releases->get( $record, true );
		} catch ( \Throwable $exception ) {
			$result = $this->error( 'failed' );
		}
		// Revalidate before touching the native cache in case HTTP callbacks changed context/state.
		if ( ! $this->allowed() || $scope !== $this->scope() ) {
			return $this->error( 'forbidden' );
		}
		wp_clean_plugins_cache( false );
		$current = $this->registry->get( $basename );
		$after   = $this->installed->get( $basename );
		if ( $current instanceof WP_Error || $current->to_array() !== $record->to_array()
			|| ( is_array( $before ) && ( ! is_array( $after ) || ( $before['Version'] ?? null ) !== ( $after['Version'] ?? null ) || ( $before['UpdateURI'] ?? null ) !== ( $after['UpdateURI'] ?? null ) ) ) ) {
			$result = $this->error( 'changed' );
		} elseif ( ( $ready_after = $this->registry->check_update_uri( $basename ) ) instanceof WP_Error ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure -- Bind each observed value exactly once beside its fail-closed predicate. Keep observed values bound to the short-circuit validation that consumes them.
			$result = $ready_after;
		}
		// Use core's invalidation API; never forge entries or erase another provider selectively.
		// Also invalidate after a failed check so an old offer is not treated as fresh.
		wp_clean_plugins_cache( true );
		if ( false !== get_site_transient( 'update_plugins' ) ) {
			return $this->error( 'cache' );
		}
		return $result instanceof WP_Error ? $result : true;
	}

	/**
	 * Check the current administration context and required capabilities.
	 *
	 * @return bool Validated result or operation outcome.
	 */
	private function allowed(): bool {
		return is_admin() && is_network_admin() === is_multisite() && current_user_can( 'update_plugins' )
			&& ( ! is_multisite() || current_user_can( 'manage_network_plugins' ) );
	}

	/**
	 * Identify the current site or network management scope.
	 *
	 * @return string Validated result or operation outcome.
	 */
	private function scope(): string {
		return ( is_multisite() ? 'network:' . get_current_network_id() : 'site:' . get_current_blog_id() ) . ':user:' . get_current_user_id();
	}

	/**
	 * Create a fixed local error without exposing untrusted diagnostics.
	 *
	 * @param string $code Fixed local diagnostic suffix.
	 * @return WP_Error Validated result or operation outcome.
	 */
	private function error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_manual_check_' . $code, __( 'The manual update check did not complete normally. Review the management page before retrying.', 'wordpress-github-updater' ) );
	}
}
