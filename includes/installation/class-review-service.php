<?php
/** Compose protected inspection and actor-bound review without installing. @package TenTGitHubUpdater */
namespace TenT\GitHubUpdater\Installation;

use TenT\GitHubUpdater\Admin_Nonce;
use TenT\GitHubUpdater\GitHub\Cached_Releases;
use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\Packages\Asset_Downloader;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-admin-nonce.php';

/** No hooks/HTTP handlers, extraction, install session, activation or registry mutation. */
final class Review_Service {
	public const PREVIEW_NONCE = '10t_gu_install_preview';

	public function __construct(
		private readonly Cached_Releases $releases = new Cached_Releases(),
		private readonly Asset_Downloader $downloader = new Asset_Downloader(),
		private readonly Destination_Check $destination = new Destination_Check(),
		private readonly Review_Storage $storage = new Review_Storage()
	) {}

	/** Inspect first, persist only the completely validated preview identity. */
	public function preview( string $url, string $nonce ): Review_Result|WP_Error {
		$allowed = $this->authorize( $nonce, self::preview_action() );
		if ( $allowed instanceof WP_Error ) {
			return $allowed;
		}
		$repository = Repository::from_url( $url );
		if ( $repository instanceof WP_Error ) {
			return $repository;
		}
		// Explicit user inspection refreshes metadata, while honoring server cooldowns.
		return $this->inspect( $repository, true, null, function ( $release, $package, $hash ) use ( $nonce ) {
			$allowed = $this->authorize( $nonce, self::preview_action() );
			if ( $allowed instanceof WP_Error ) {
				return $allowed;
			}
			$record = $this->storage->issue( $release, $package, $hash );
			return $record instanceof WP_Error ? $record : new Review_Result( $record, $package );
		} );
	}

	/** Bind inspection to the current site or network as well as the native actor/session. */
	public static function preview_action(): string {
		return Admin_Nonce::action( self::PREVIEW_NONCE );
	}

	/** Nonce is bound to this exact token; posted URLs/paths/identity are never accepted. */
	public static function confirmation_action( string $token ): string {
		return Admin_Nonce::action( '10t_gu_install_confirm_' . hash( 'sha256', $token ) );
	}

	/**
	 * Consume before fresh retrieval; failures require new inspection, not replay.
	 * Future installer must revalidate in its own protected mutation scope, never
	 * use this path-free result as permission to copy a package later.
	 */
	public function confirm( string $token, string $nonce ): Review_Result|WP_Error {
		$allowed = $this->authorize( $nonce, self::confirmation_action( $token ) );
		if ( $allowed instanceof WP_Error ) {
			return $allowed;
		}
		$record = $this->storage->consume( $token );
		if ( $record instanceof WP_Error ) {
			return $record;
		}
		$repository = Repository::from_url( $record->to_array()['identity']['repository_url'] );
		if ( $repository instanceof WP_Error ) {
			return $repository;
		}
		return $this->inspect( $repository, true, $record, function ( $release, $package, $hash ) use ( $record, $nonce, $token ) {
			$allowed = $this->authorize( $nonce, self::confirmation_action( $token ) );
			if ( $allowed instanceof WP_Error ) {
				return $allowed;
			}
			return $record->is_current() ? new Review_Result( $record, $package ) : $this->error( 'expired' );
		} );
	}

	private function inspect( Repository $repository, bool $force, ?Review_Record $expected, callable $consume ): Review_Result|WP_Error {
		$releases = $this->releases->get( $repository, $force );
		if ( $releases instanceof WP_Error ) {
			return $releases;
		}
		$release = Release_Discovery::select( $releases, $repository );
		if ( $release instanceof WP_Error ) {
			return $release;
		}
		if ( null !== $expected && ( ! $expected->is_current() || ! $this->same_selection( $expected, $release ) ) ) {
			return $this->error( 'changed' );
		}
		$result = $this->downloader->with_file( $release->asset, function ( string $path ) use ( $release, $expected, $consume ) {
			$before = $this->digest( $path );
			if ( false === $before ) {
				return $this->error( 'bytes' );
			}
			$package = Package_Discovery::check( $path, $release );
			if ( $package instanceof WP_Error ) {
				return $package;
			}
			$filesystem = $this->initialize_filesystem();
			if ( $filesystem instanceof WP_Error ) {
				return $filesystem;
			}
			$available = $this->destination->check( $package->registration );
			if ( $available instanceof WP_Error ) {
				return $available;
			}
			$after = $this->digest( $path );
			if ( false === $after || ! hash_equals( $before, $after ) ) {
				return $this->error( 'bytes' );
			}
			if ( null !== $expected && ( ! $expected->is_current() || ! $expected->matches( $release, $package, $after ) ) ) {
				return $this->error( 'changed' );
			}
			return $consume( $release, $package, $after );
		} );
		return $result instanceof Review_Result && ! $result->review->is_current() ? $this->error( 'expired' ) : $result;
	}

	/** Initialize in this inspection request; never prompt for FTP/SSH credentials. */
	private function initialize_filesystem(): true|WP_Error {
		global $wp_filesystem;
		if ( $wp_filesystem instanceof \WP_Filesystem_Direct && ( $wp_filesystem->method ?? null ) === 'direct' ) {
			return true;
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) || ! WP_Filesystem( false, WP_PLUGIN_DIR )
			|| ! ( $wp_filesystem instanceof \WP_Filesystem_Direct ) || ( $wp_filesystem->method ?? null ) !== 'direct' ) {
			return $this->error( 'filesystem' );
		}
		return true;
	}

	private function same_selection( Review_Record $record, Release_Discovery $release ): bool {
		$data = $record->to_array()['identity'];
		foreach ( array( 'repository_url', 'release_id', 'tag_name', 'version' ) as $field ) {
			if ( $data[$field] !== $release->$field ) {
				return false;
			}
		}
		foreach ( array( 'id', 'name', 'size', 'api_url', 'download_url' ) as $field ) {
			if ( $data['asset'][$field] !== $release->asset->$field ) {
				return false;
			}
		}
		return true;
	}

	private function digest( string $path ): string|false {
		clearstatcache();
		return is_file( $path ) && ! is_link( $path ) ? hash_file( 'sha256', $path ) : false;
	}

	private function authorize( string $nonce, string $action ): true|WP_Error {
		if ( ! is_admin() || is_network_admin() !== is_multisite() || ! current_user_can( 'install_plugins' ) || ! current_user_can( 'update_plugins' )
			|| ( is_multisite() && ! current_user_can( 'manage_network_plugins' ) ) || get_current_user_id() <= 0 || '' === wp_get_session_token() ) {
			return $this->error( 'forbidden' );
		}
		return wp_verify_nonce( $nonce, $action ) ? true : $this->error( 'nonce' );
	}

	private function error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_install_check_' . $code, __( 'The installation review could not be verified. Check permissions and inspect the repository again before confirming. No plugin was installed.', 'wordpress-github-updater' ) );
	}
}
