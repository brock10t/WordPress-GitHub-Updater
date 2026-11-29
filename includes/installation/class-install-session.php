<?php
/**
 * Scoped native installation of one confirmed absent plugin identity.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

use TenT\GitHubUpdater\GitHub\Cached_Releases;
use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\Packages\Asset_Downloader;
use TenT\GitHubUpdater\Packages\Staged_Files;
use TenT\GitHubUpdater\Registry\Registration;
use TenT\GitHubUpdater\Registry\Registry;
use TenT\GitHubUpdater\Registry\Registry_Lock;
use TenT\GitHubUpdater\Updates\Upgrade_Lock;
use WP_Error;
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/** Unhooked entry; no install action/UI or activation registered. Stable primary required. */
final class Install_Session {
	/**
	 * In-process guard or currently bound native session.
	 *
	 * @var bool
	 */
	private static bool $active = false;
	/**
	 * Original native upgrader bound to this operation.
	 *
	 * @var Install_Upgrader|null
	 */
	private ?Install_Upgrader $upgrader = null;
	/**
	 * Canonical native staging directory for the current item.
	 *
	 * @var string|null
	 */
	private ?string $working = null;
	/**
	 * Original staging-node metadata used to detect replacement.
	 *
	 * @var array|null
	 */
	private ?array $working_stat = null;
	/**
	 * Original destination-node metadata used to detect replacement.
	 *
	 * @var array|null
	 */
	private ?array $target_stat = null;
	/**
	 * Current validated native lifecycle phase.
	 *
	 * @var string
	 */
	private string $phase = 'closed';
	/**
	 * Opaque token binding native callbacks to this operation.
	 *
	 * @var string
	 */
	private string $token;
	/**
	 * Protected local ZIP path valid only within the active scope.
	 *
	 * @var string
	 */
	private string $zip;
	/**
	 * Expected SHA256 digest of the protected ZIP bytes.
	 *
	 * @var string
	 */
	private string $hash;
	/**
	 * Immutable selected plugin identity.
	 *
	 * @var Registration
	 */
	private Registration $record;
	/**
	 * Actor-bound single-use installation review.
	 *
	 * @var Review_Record
	 */
	private Review_Record $review;
	/**
	 * Scoped authorization recheck callback.
	 *
	 * @var \Closure
	 */
	private \Closure $authorize;

	/**
	 * Initialize install session state and concrete dependencies.
	 *
	 * @param Upgrade_Lock     $tree Tree for the current operation.
	 * @param Registry         $registry Registry for the current operation.
	 * @param Review_Storage   $reviews Reviews for the current operation.
	 * @param Cached_Releases  $releases Releases for the current operation.
	 * @param Asset_Downloader $downloader Downloader for the current operation.
	 */
	public function __construct(
		private readonly Upgrade_Lock $tree = new Upgrade_Lock(),
		private readonly Registry $registry = new Registry(),
		private readonly Review_Storage $reviews = new Review_Storage(),
		private readonly Cached_Releases $releases = new Cached_Releases(),
		private readonly Asset_Downloader $downloader = new Asset_Downloader()
	) {}

	/**
	 * Consume review, freshly validate under both scopes, copy and strictly register, never activate.
	 *
	 * @param string                 $token Actor-bound single-use review token.
	 * @param string                 $nonce Native scoped form nonce.
	 * @param \WP_Upgrader_Skin|null $skin Native upgrader skin for the current operation.
	 * @return Registration|WP_Error Validated result or operation outcome.
	 */
	public function run( string $token, string $nonce, ?\WP_Upgrader_Skin $skin = null ): Registration|WP_Error {
		$this->authorize = fn() => is_admin() && is_network_admin() === is_multisite() && current_user_can( 'install_plugins' ) && current_user_can( 'update_plugins' )
			&& ( ! is_multisite() || current_user_can( 'manage_network_plugins' ) ) && get_current_user_id() > 0 && '' !== wp_get_session_token()
			&& wp_verify_nonce( $nonce, Review_Service::confirmation_action( $token ) );
		if ( ! ( $this->authorize )() || self::$active ) {
			return $this->error( 'context' ); }
		foreach ( array( 'upgrader_package_options', 'upgrader_pre_download', 'upgrader_pre_install', 'upgrader_source_selection', 'pre_unzip_file', 'unzip_file' ) as $hook ) {
			if ( doing_filter( $hook ) ) {
				return $this->error( 'nested' ); }
		}
		if ( ! class_exists( '\Plugin_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php'; }
		$base = rtrim( WP_PLUGIN_DIR, '/' );
		if ( is_link( $base ) || ! is_dir( $base ) || realpath( $base ) !== $base || ! is_writable( $base ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- The direct-filesystem gate checks the same canonical local destination used for native replacement.
			return $this->error( 'filesystem' ); }
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php'; }
		global $wp_filesystem;
		if ( ! ( $wp_filesystem instanceof \WP_Filesystem_Direct ) || ( $wp_filesystem->method ?? null ) !== 'direct' ) {
			if ( 'direct' !== get_filesystem_method( array(), WP_PLUGIN_DIR ) || ! WP_Filesystem() ) {
				return $this->error( 'filesystem' ); }
		}
		require_once __DIR__ . '/class-install-upgrader.php';
		self::$active = true;
		try {
			return $this->tree->run(
				function () use ( $token, $skin ) {
					$review = $this->reviews->consume( $token );
					if ( $review instanceof WP_Error ) {
						return $review; }
					$this->review = $review;
					$data         = $review->to_array()['identity'];
					$this->record = Registration::from_array( $data['registration'] );
					return $this->registry->with_installation(
						$this->record,
						$data['tag_name'],
						$this->tree,
						function ( $complete, $state ) use ( $data, $skin ) {
							$available = ( new Destination_Check() )->check( $this->record );
							if ( $available instanceof WP_Error ) {
								return $available; }
							$repository = Repository::from_url( $data['repository_url'] );
							$releases   = $this->releases->get( $repository, true );
							if ( $releases instanceof WP_Error ) {
								return $releases; }
							$release = Release_Discovery::select( $releases, $repository );
							if ( $release instanceof WP_Error ) {
								return $release; }
							foreach ( array( 'repository_url', 'release_id', 'tag_name', 'version' ) as $field ) {
								if ( $data[ $field ] !== $release->$field ) {
									return $this->error( 'changed' ); }
							}
							foreach ( $data['asset'] as $field => $value ) {
								if ( $value !== $release->asset->$field ) {
									return $this->error( 'changed' ); }
							}
							return $this->downloader->with_file(
								$release->asset,
								function ( string $path ) use ( $release, $skin, $complete, $state ) {
									$this->zip  = $path;
									$this->hash = hash_file( 'sha256', $path );
									$package    = Package_Discovery::check( $path, $release );
									if ( $package instanceof WP_Error ) {
										return $package; }
									if ( ! $this->review->matches( $release, $package, $this->hash ) ) {
										return $this->error( 'changed' ); }
									$ready = $this->recheck();
									if ( $ready instanceof WP_Error ) {
										return $ready; }
									return $this->execute( $skin, $complete, $state );
								}
							);
						}
					);
				}
			);
		} catch ( \Throwable $exception ) {
			return $this->error( 'exception' ); } finally {
			self::$active = false; }
	}

	/**
	 * Verify that the current operation still owns its required scope.
	 *
	 * @return bool Validated result or operation outcome.
	 */
	private function owned(): bool {
		return $this->tree->is_owned() && ( new Registry_Lock() )->is_owned(); }
	/**
	 * Resolve the exact destination of the selected plugin identity.
	 *
	 * @return string Validated result or operation outcome.
	 */
	private function target(): string {
		return rtrim( WP_PLUGIN_DIR, '/' ) . '/' . $this->record->plugin_slug; }
	/**
	 * Verify that the selected physical destination has not changed.
	 *
	 * @return bool Validated result or operation outcome.
	 */
	private function same_target(): bool {
		clearstatcache();
		$stat = @lstat( $this->target() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races.
		return null !== $this->target_stat && false !== $stat && ! is_link( $this->target() ) && 0040000 === ( $stat['mode'] & 0170000 ) && ! ( $stat['mode'] & 07000 )
			&& $stat['dev'] === $this->target_stat['dev'] && $stat['ino'] === $this->target_stat['ino'] && realpath( $this->target() ) === $this->target();
	}
	/**
	 * Repeat protected-byte, current-state and optional staged-tree checks.
	 *
	 * @param bool $staged Whether the native staged tree must also be checked.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	private function recheck( bool $staged = false ): true|WP_Error {
		if ( ! $this->owned() || ! ( $this->authorize )() || ! $this->review->is_current() || ! is_file( $this->zip ) || is_link( $this->zip ) || hash_file( 'sha256', $this->zip ) !== $this->hash ) {
			return $this->error( 'ownership' ); }
		$available = ( new Destination_Check() )->check( $this->record );
		if ( $available instanceof WP_Error ) {
			return $available; }
		if ( $staged ) {
			$checked = ( new Staged_Files() )->check( $this->zip, $this->working, $this->record );
			if ( $checked instanceof WP_Error ) {
				return $checked; }
		}
		return $this->owned() ? true : $this->error( 'ownership' );
	}

	/**
	 * Run the bound native installation consumer inside retained ownership.
	 *
	 * @param mixed    $skin Native upgrader skin for the current operation.
	 * @param \Closure $complete Scoped completion callback.
	 * @param \Closure $state Scoped state-read callback.
	 * @return Registration|WP_Error Validated result or operation outcome.
	 */
	private function execute( $skin, \Closure $complete, \Closure $state ): Registration|WP_Error {
		$this->token        = bin2hex( random_bytes( 32 ) );
		$this->phase        = 'prepared';
		$this->working      = null;
		$this->working_stat = null;
		$this->target_stat  = null;
		$this->upgrader     = new Install_Upgrader( $skin, $this );
		add_filter( 'upgrader_source_selection', array( $this, 'source' ), PHP_INT_MAX, 4 );
		$result = $this->error( 'incomplete' );
		try {
			$this->upgrader->init();
			$this->upgrader->install_strings();
			$native = $this->upgrader->run(
				array(
					'package'           => $this->zip,
					'destination'       => WP_PLUGIN_DIR,
					'clear_destination' => false,
					'clear_working'     => false,
					'hook_extra'        => array(
						'type'         => 'plugin',
						'action'       => 'install',
						'plugin'       => $this->record->plugin_basename,
						'_10t_install' => $this->token,
					),
				)
			);
			if ( $native instanceof WP_Error ) {
				$result = $native; } elseif ( ! is_array( $native ) || 'copy_ready' !== $this->phase || ! $this->same_target() || ! $this->owned() || ! ( $this->authorize )() || ! $this->review->is_current() || hash_file( 'sha256', $this->zip ) !== $this->hash ) {
				$result = $this->error( 'incomplete' ); } else {
								$checked = ( new Staged_Files() )->check_installed( $this->zip, $this->record );
					if ( $checked instanceof WP_Error ) {
						$result = $checked;
					} elseif ( ! $this->owned() || ! $this->same_target() || ! ( $this->authorize )() || ! $this->review->is_current() || hash_file( 'sha256', $this->zip ) !== $this->hash ) {
						$result = $this->error( 'ownership' );
					} else {
						$result = $complete();
					}
				}
		} catch ( \Throwable $exception ) {
			$result = $this->error( 'exception' ); } finally {
			remove_filter( 'upgrader_source_selection', array( $this, 'source' ), PHP_INT_MAX );
			$this->phase = 'closed';
			try {
				if ( $result instanceof WP_Error && null !== $this->target_stat ) {
					if ( ! $this->owned() || 'absent' !== $state() || ! $this->same_target() ) {
						$result = $this->error( 'retained' ); } else {
						$list  = scandir( $this->target() );
						$safe  = array() === array_values( array_diff( $list, array( '.', '..' ) ) ) || true === ( new Staged_Files() )->check_installed( $this->zip, $this->record );
						$count = 0;
						if ( ! $safe || ! $this->remove_tree( $this->target(), $this->target_stat, 0, $count ) ) {
							$result = $this->error( 'retained' ); }
						}
				}
			} catch ( \Throwable $exception ) {
				$result = $this->error( 'retained' ); }
			try {
				if ( null !== $this->working ) {
					$count = 0;
					if ( ! $this->remove_tree( $this->working, $this->working_stat, 0, $count ) ) {
						$result = $this->error( 'staging_cleanup' ); }
				}
			} catch ( \Throwable $exception ) {
				$result = $this->error( 'staging_cleanup' ); }
			wp_clean_plugins_cache( false );
			}
			return $result;
	}

	/**
	 * Validate and bind the native package download request.
	 *
	 * @param mixed            $package Selected package, metadata or native package request.
	 * @param mixed            $extra Native upgrader identity context.
	 * @param Install_Upgrader $upgrader Original bound native upgrader instance.
	 * @return string|WP_Error Validated result or operation outcome.
	 */
	public function download( $package, $extra, Install_Upgrader $upgrader ): string|WP_Error {
		if ( $upgrader !== $this->upgrader || $package !== $this->zip || ! $this->matches( $extra ) || 'prepared' !== $this->phase ) {
			return $this->error( 'context' ); }
		$valid = $this->recheck();
		if ( $valid instanceof WP_Error ) {
			return $valid; }
		$this->phase = 'downloaded';
		return $this->zip;
	}
	/**
	 * Validate the protected archive before native unpacking.
	 *
	 * @param mixed            $package Selected package, metadata or native package request.
	 * @param Install_Upgrader $upgrader Original bound native upgrader instance.
	 * @return string|WP_Error Validated result or operation outcome.
	 */
	public function unpack( $package, Install_Upgrader $upgrader ): string|WP_Error {
		if ( $upgrader !== $this->upgrader || $package !== $this->zip || 'downloaded' !== $this->phase ) {
			return $this->error( 'context' ); }
		$valid = $this->recheck();
		if ( $valid instanceof WP_Error ) {
			return $valid; }
		$temp = wp_tempnam( '10t-install-stage' );
		if ( ! is_string( $temp ) || is_link( $temp ) || ! is_file( $temp ) || ! unlink( $temp ) || ! mkdir( $temp, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Unfilterable cleanup of the owned temporary node preserves the validated target path. The direct-only safety probe and owned private tree require exact local-node semantics.
			return $this->error( 'staging' ); }
		$this->working      = $temp;
		$this->working_stat = lstat( $temp );
		$plugins            = realpath( WP_PLUGIN_DIR );
		if ( realpath( $temp ) !== $temp || is_link( $temp ) || false === $plugins || $temp === $plugins || str_starts_with( $temp, $plugins . '/' ) || str_starts_with( $plugins, $temp . '/' ) ) {
			return $this->error( 'staging' ); }
		$unzipped = unzip_file( $this->zip, $temp );
		if ( true !== $unzipped ) {
			return $unzipped instanceof WP_Error ? $unzipped : $this->error( 'staging' ); }
		$valid = $this->recheck( true );
		if ( $valid instanceof WP_Error ) {
			return $valid; }
		$this->phase = 'staged';
		return $temp;
	}
	/**
	 * Bind the original native install arguments and destination.
	 *
	 * @param array            $args Original native operation arguments.
	 * @param Install_Upgrader $upgrader Original bound native upgrader instance.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	public function install_args( array $args, Install_Upgrader $upgrader ): true|WP_Error {
		if ( $upgrader !== $this->upgrader || ! $this->matches( $args['hook_extra'] ?? null ) || ( $args['source'] ?? null ) !== $this->working || ( $args['destination'] ?? null ) !== WP_PLUGIN_DIR || false !== ( $args['clear_destination'] ?? null ) || false !== ( $args['clear_working'] ?? null ) || true !== ( $args['abort_if_destination_exists'] ?? true ) || 'staged' !== $this->phase || isset( $args['hook_extra']['temp_backup'] ) ) {
			return $this->error( 'context' ); }
		$valid = $this->recheck( true );
		if ( $valid instanceof WP_Error ) {
			return $valid; }
		// Append after source filters added during package-option processing.
		remove_filter( 'upgrader_source_selection', array( $this, 'source' ), PHP_INT_MAX );
		add_filter( 'upgrader_source_selection', array( $this, 'source' ), PHP_INT_MAX, 4 );
		return true;
	}
	/**
	 * Validate the original native source selection before copying.
	 *
	 * @param mixed $source Incoming native source path or error.
	 * @param mixed $remote Native extraction working directory.
	 * @param mixed $upgrader Original bound native upgrader instance.
	 * @param mixed $extra Native upgrader identity context.
	 * @return mixed Validated result or operation outcome.
	 */
	public function source( $source, $remote, $upgrader, $extra ): mixed {
		if ( $source instanceof WP_Error ) {
			return $source; }
		if ( $upgrader !== $this->upgrader || ! $this->matches( $extra ) || 'staged' !== $this->phase || $remote !== $this->working || ! is_string( $source ) || rtrim( $source, '/' ) !== $this->working . '/' . $this->record->plugin_slug ) {
			return $this->error( 'context' ); }
		$valid = $this->recheck( true );
		if ( $valid instanceof WP_Error ) {
			return $valid; }
		if ( ! @mkdir( $this->target(), defined( 'FS_CHMOD_DIR' ) ? FS_CHMOD_DIR : 0755 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races. The direct-only safety probe and owned private tree require exact local-node semantics.
			return $this->error( 'exists' ); }
		$this->target_stat = lstat( $this->target() );
		$this->phase       = 'copy_ready';
		return $source;
	}
	/**
	 * Check whether native context belongs to the current bound item.
	 *
	 * @param mixed $extra Native upgrader identity context.
	 * @return bool Validated result or operation outcome.
	 */
	private function matches( mixed $extra ): bool {
		return isset( $this->token, $this->record ) && is_array( $extra ) && ( $extra['_10t_install'] ?? null ) === $this->token && ( $extra['plugin'] ?? null ) === $this->record->plugin_basename && ( $extra['type'] ?? null ) === 'plugin' && ( $extra['action'] ?? null ) === 'install';
	}
	/**
	 * Remove only the owned temporary tree without following links.
	 *
	 * @param string     $path Absolute caller-owned local path.
	 * @param array|null $initial Initial owned-node metadata, when available.
	 * @param int        $depth Current bounded traversal depth.
	 * @param int        $count Running count of visited filesystem nodes.
	 * @return bool Validated result or operation outcome.
	 */
	private function remove_tree( string $path, ?array $initial, int $depth, int &$count ): bool {
		clearstatcache();
		if ( ! file_exists( $path ) && ! is_link( $path ) ) {
			return true; }
		$stat = lstat( $path );
		if ( 0 === $depth && ( null === $initial || $stat['dev'] !== $initial['dev'] || $stat['ino'] !== $initial['ino'] || 0040000 !== ( $stat['mode'] & 0170000 ) || is_link( $path ) ) ) {
			return false; }
		if ( ++$count > 5001 || $depth > 20 ) {
			return false; }
		if ( 0040000 !== ( $stat['mode'] & 0170000 ) ) {
			return unlink( $path ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Unfilterable cleanup of the owned temporary node preserves the validated target path.
		$dir = opendir( $path );
		if ( false === $dir ) {
			return false; }
		$ok = true;
		try {
			while ( false !== ( $name = readdir( $dir ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Bind each observed read exactly once beside its fail-closed loop predicate.
				if ( '.' !== $name && '..' !== $name && ! $this->remove_tree( $path . '/' . $name, null, $depth + 1, $count ) ) {
					$ok = false;
				}
			}
		} finally {
			closedir( $dir ); }
		return $ok && rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only the bounded owned local tree is removed after node-identity checks.
	}
	/**
	 * Create a fixed local error without exposing untrusted diagnostics.
	 *
	 * @param string $code Fixed local diagnostic suffix.
	 * @return WP_Error Validated result or operation outcome.
	 */
	private function error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_install_session_' . $code, __( 'The installation could not complete safely. Inspect registry and any retained destination before retrying. No automatic activation was performed.', 'wordpress-github-updater' ) ); }
}
