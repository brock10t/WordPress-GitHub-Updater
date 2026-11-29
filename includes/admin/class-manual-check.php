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
	public function __construct(
		private readonly Registry $registry = new Registry(),
		private readonly Installed_Plugins $installed = new Installed_Plugins(),
		private readonly Release_Check $releases = new Release_Check()
	) {}

	/** No package downloads, registry writes or synchronous checks of other providers. */
	public function run( string $basename ): true|WP_Error {
		if ( ! $this->allowed() ) {
			return $this->error( 'forbidden' );
		}
		$scope = $this->scope();
		$record = $this->registry->get( $basename );
		if ( $record instanceof WP_Error ) {
			return $record;
		}
		if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
		$before = $this->installed->get( $basename );
		$ready = $this->registry->check_update_uri( $basename );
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
		$after = $this->installed->get( $basename );
		if ( $current instanceof WP_Error || $current->to_array() !== $record->to_array()
			|| ( is_array( $before ) && ( ! is_array( $after ) || ( $before['Version'] ?? null ) !== ( $after['Version'] ?? null ) || ( $before['UpdateURI'] ?? null ) !== ( $after['UpdateURI'] ?? null ) ) ) ) {
			$result = $this->error( 'changed' );
		} elseif ( ( $ready_after = $this->registry->check_update_uri( $basename ) ) instanceof WP_Error ) {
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

	private function allowed(): bool {
		return is_admin() && is_network_admin() === is_multisite() && current_user_can( 'update_plugins' )
			&& ( ! is_multisite() || current_user_can( 'manage_network_plugins' ) );
	}

	private function scope(): string {
		return ( is_multisite() ? 'network:' . get_current_network_id() : 'site:' . get_current_blog_id() ) . ':user:' . get_current_user_id();
	}

	private function error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_manual_check_' . $code, __( 'The manual update check did not complete normally. Review the management page before retrying.', 'wordpress-github-updater' ) );
	}
}
