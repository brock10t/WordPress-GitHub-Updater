<?php
/**
 * Bound single-item native execution within validated ownership.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Updates;

use TenT\GitHubUpdater\GitHub\Release_Candidate;
use TenT\GitHubUpdater\Registry\Registration;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Explicit entry only; no public offer or automatic dispatcher is registered. */
final class Native_Session {
	/**
	 * In-process guard or currently bound native session.
	 *
	 * @var self|null
	 */
	private static ?self $active = null;
	/**
	 * Immutable selected plugin identity.
	 *
	 * @var Registration
	 */
	private Registration $record;
	/**
	 * Protected local ZIP path valid only within the active scope.
	 *
	 * @var string
	 */
	private string $zip;
	/**
	 * Opaque token binding native callbacks to this operation.
	 *
	 * @var string
	 */
	private string $token;
	/**
	 * Scoped package and staged-file revalidation callback.
	 *
	 * @var \Closure
	 */
	private \Closure $recheck;
	/**
	 * Original native upgrader bound to this operation.
	 *
	 * @var Session_Upgrader|null
	 */
	private ?Session_Upgrader $upgrader = null;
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
	 * Current validated native lifecycle phase.
	 *
	 * @var string
	 */
	private string $phase = 'closed';
	/**
	 * Original native backup arguments retained for identity checks.
	 *
	 * @var array
	 */
	private array $backup = array();

	/**
	 * Initialize native session state and concrete dependencies.
	 *
	 * @param Validated_Handoff $handoff Handoff for the current operation.
	 */
	public function __construct( private readonly Validated_Handoff $handoff = new Validated_Handoff() ) {}
	/**
	 * Return the currently active native session, when one exists.
	 *
	 * @return ?self Validated result or operation outcome.
	 */
	public static function current(): ?self {
		return self::$active; }

	/**
	 * Caller owns authorization. All scopes span the fresh native item, backup
	 * completion and staging cleanup. Never call from an already-running upgrade.
	 *
	 * @param Registration           $record Current identity or actor-bound review snapshot.
	 * @param Release_Candidate      $candidate Selected immutable release metadata.
	 * @param \WP_Upgrader_Skin|null $skin Native upgrader skin for the current operation.
	 * @return array|WP_Error Native install result; no full-site atomicity promise.
	 */
	public function run( Registration $record, Release_Candidate $candidate, ?\WP_Upgrader_Skin $skin = null ): array|WP_Error {
		if ( null !== self::$active ) {
			return $this->error( 'busy' );
		}
		if ( ! class_exists( '\Plugin_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php'; }
		// An outer Plugin_Upgrader::upgrade/bulk_upgrade has already installed
		// activation callbacks. Do not borrow that in-progress lifecycle.
		$hook = $GLOBALS['wp_filter']['upgrader_pre_install'] ?? null;
		foreach ( is_object( $hook ) ? ( $hook->callbacks ?? array() ) : array() as $callbacks ) {
			foreach ( $callbacks as $item ) {
				$callback = $item['function'] ?? null;
				if ( is_array( $callback ) && ( $callback[0] ?? null ) instanceof \Plugin_Upgrader && in_array( $callback[1] ?? '', array( 'deactivate_plugin_before_upgrade', 'active_before' ), true ) ) {
					return $this->error( 'nested' );
				}
			}
		}

		require_once __DIR__ . '/class-session-upgrader.php';
		return $this->handoff->run(
			$record,
			$candidate,
			function ( string $zip, \Closure $recheck, \Closure $ownership ) use ( $record, $skin ) {
				$this->record       = $record;
				$this->zip          = $zip;
				$this->recheck      = $recheck;
				$this->token        = bin2hex( random_bytes( 32 ) );
				$this->phase        = 'prepared';
				$this->working      = null;
				$this->working_stat = null;
				$this->backup       = array(
					'slug' => $record->plugin_slug,
					'src'  => WP_PLUGIN_DIR,
					'dir'  => 'plugins',
				);
				$base               = rtrim( WP_CONTENT_DIR, '/' );
				if ( realpath( $base ) !== $base || is_link( $base ) ) {
					return $this->error( 'destination' );
				}
				foreach ( array( $base . '/upgrade-temp-backup', $base . '/upgrade-temp-backup/plugins' ) as $parent ) {
					if ( is_link( $parent ) || ( file_exists( $parent ) && ( ! is_dir( $parent ) || realpath( $parent ) !== $parent ) ) ) {
						return $this->error( 'backup' );
					}
				}
				$backup_path = $base . '/upgrade-temp-backup/plugins/' . $record->plugin_slug;
				if ( file_exists( $backup_path ) || is_link( $backup_path ) ) {
					return $this->error( 'backup' );
				}
				$this->upgrader = new Session_Upgrader( $skin, $this );
				self::$active   = $this;
				add_filter( 'upgrader_source_selection', array( $this, 'final_source' ), PHP_INT_MAX, 4 );
				$result = $this->error( 'incomplete' );
				try {
					$this->upgrader->init();
					$this->upgrader->upgrade_strings();
					$result = $this->upgrader->run(
						array(
							'package'           => $zip,
							'destination'       => WP_PLUGIN_DIR,
							'clear_destination' => true,
							'clear_working'     => true,
							'hook_extra'        => array(
								'type'         => 'plugin',
								'action'       => 'update',
								'plugin'       => $record->plugin_basename,
								'temp_backup'  => $this->backup,
								'_10t_session' => $this->token,
							),
						)
					);
					if ( ! is_array( $result ) || 'installed' !== $this->phase ) {
						$result = $result instanceof WP_Error ? $result : $this->error( 'incomplete' ); }
				} catch ( \Throwable $exception ) {
					$result = $this->error( 'exception' );
				} finally {
					try {
						if ( ! $ownership() ) {
							$result = $this->error( 'ownership_lost' );
						} elseif ( $result instanceof WP_Error ) {
							$restored = $this->upgrader->restore_temp_backup( array( $this->backup ) );
							if ( true !== $restored ) {
								$result = $this->error( 'rollback' ); }
						}
						// Never delete a backup after a failed restoration.
						if ( ! $result instanceof WP_Error || ! in_array( $result->get_error_code(), array( 'github_updater_session_rollback', 'github_updater_session_ownership_lost' ), true ) ) {
							$deleted = $this->upgrader->delete_temp_backup( array( $this->backup ) );
							if ( true !== $deleted ) {
								$result = $this->error( 'backup_cleanup' ); }
						}
					} catch ( \Throwable $exception ) {
						$result = $this->error( 'rollback' ); } finally {
										remove_action( 'shutdown', array( $this->upgrader, 'restore_temp_backup' ), 10 );
										remove_action( 'shutdown', array( $this->upgrader, 'delete_temp_backup' ), 100 );
										remove_filter( 'upgrader_source_selection', array( $this, 'final_source' ), PHP_INT_MAX );
										wp_clean_plugins_cache( false );
										$this->phase  = 'closed';
										self::$active = null;
						if ( null !== $this->working ) {
							$count = 0;
							if ( ! $this->remove_tree( $this->working, 0, $count ) ) {
								$result = $this->error( 'staging_cleanup' ); }
						}
						}
				}
				return $result;
			}
		);
	}

	/**
	 * Check whether native context belongs to the current bound item.
	 *
	 * @param mixed $extra Native upgrader identity context.
	 * @return bool Validated result or operation outcome.
	 */
	public function matches( mixed $extra ): bool {
		return self::$active === $this && is_array( $extra ) && ( $extra['_10t_session'] ?? null ) === $this->token
			&& ( $extra['plugin'] ?? null ) === $this->record->plugin_basename && ( $extra['type'] ?? null ) === 'plugin' && ( $extra['action'] ?? null ) === 'update';
	}
	/**
	 * Validate and bind the native package download request.
	 *
	 * @param mixed $reply Incoming native download shortcut or error.
	 * @param mixed $package Selected package, metadata or native package request.
	 * @param mixed $upgrader Original bound native upgrader instance.
	 * @param mixed $extra Native upgrader identity context.
	 * @return mixed Validated result or operation outcome.
	 */
	public function download( mixed $reply, mixed $package, mixed $upgrader, mixed $extra ): mixed {
		if ( $upgrader !== $this->upgrader || ! $this->matches( $extra ) || false !== $reply || $package !== $this->zip || 'prepared' !== $this->phase ) {
			return $this->error( 'context' );
		}
		$valid = ( $this->recheck )();
		if ( $valid instanceof WP_Error ) {
			return $valid;
		}
		$this->phase = 'downloaded';
		return $this->zip;
	}
	/**
	 * Revalidate the bound item before native pre-install mutation.
	 *
	 * @param mixed $value Input value to validate without normalization.
	 * @param mixed $extra Native upgrader identity context.
	 * @return mixed Validated result or operation outcome.
	 */
	public function pre_install( mixed $value, mixed $extra ): mixed {
		if ( ! $this->matches( $extra ) || 'staged' !== $this->phase || null === $this->working ) {
			return $this->error( 'context' );
		}
		$valid = ( $this->recheck )( $this->working );
		if ( $valid instanceof WP_Error ) {
			return $valid;
		}
		$this->phase = 'preinstalled';
		return $value;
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
	public function source( mixed $source, mixed $remote, mixed $upgrader, mixed $extra ): mixed {
		if ( $upgrader !== $this->upgrader || ! $this->matches( $extra ) || 'preinstalled' !== $this->phase || $remote !== $this->working || ! is_string( $source ) || rtrim( $source, '/' ) !== $this->working . '/' . $this->record->plugin_slug ) {
			return $this->error( 'context' );
		}
		$valid = ( $this->recheck )( $this->working );
		if ( $valid instanceof WP_Error ) {
			return $valid;
		}
		$this->phase = 'copy_ready';
		return $source;
	}

	/**
	 * Recheck after pre-existing source filters, before native backup/deletion.
	 *
	 * @param mixed $source Incoming native source path or error.
	 * @param mixed $remote Native extraction working directory.
	 * @param mixed $upgrader Original bound native upgrader instance.
	 * @param mixed $extra Native upgrader identity context.
	 * @return mixed Validated result or operation outcome.
	 */
	public function final_source( mixed $source, mixed $remote, mixed $upgrader, mixed $extra ): mixed {
		if ( $source instanceof WP_Error ) {
			return $source;
		}
		if ( ! $this->matches( $extra ) || $upgrader !== $this->upgrader || 'copy_ready' !== $this->phase || $remote !== $this->working || ! is_string( $source ) || rtrim( $source, '/' ) !== $this->working . '/' . $this->record->plugin_slug ) {
			return $this->error( 'context' );
		}
		$valid = ( $this->recheck )( $this->working );
		return $valid instanceof WP_Error ? $valid : $source;
	}
	/**
	 * Validate the original upgrader and exact requested package.
	 *
	 * @param mixed            $package Selected package, metadata or native package request.
	 * @param mixed            $extra Native upgrader identity context.
	 * @param Session_Upgrader $upgrader Original bound native upgrader instance.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	public function download_args( mixed $package, mixed $extra, Session_Upgrader $upgrader ): true|WP_Error {
		return $this->upgrader === $upgrader && $package === $this->zip && $this->matches( $extra ) && 'prepared' === $this->phase ? true : $this->error( 'context' );
	}

	/**
	 * Private staging replaces core's shared upgrade-directory purge.
	 *
	 * @param mixed            $package Selected package, metadata or native package request.
	 * @param Session_Upgrader $upgrader Original bound native upgrader instance.
	 * @return mixed Validated result or operation outcome.
	 */
	public function unpack( mixed $package, Session_Upgrader $upgrader ): mixed {
		if ( $upgrader !== $this->upgrader || $package !== $this->zip || 'downloaded' !== $this->phase ) {
			return $this->error( 'context' );
		}
		$valid = ( $this->recheck )();
		if ( $valid instanceof WP_Error ) {
			return $valid; }
		$temp = wp_tempnam( '10t-gu-stage' );
		if ( ! is_string( $temp ) || ! is_file( $temp ) || is_link( $temp ) || ! unlink( $temp ) || ! mkdir( $temp, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Unfilterable cleanup of the owned temporary node preserves the validated target path. The direct-only safety probe and owned private tree require exact local-node semantics.
			return $this->error( 'staging' );
		}
		$this->working      = $temp;
		$this->working_stat = lstat( $temp );
		if ( realpath( $temp ) !== $temp || ! chmod( $temp, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Protected local temporary files require an exact private mode before their bytes are trusted.
			return $this->error( 'staging' );
		}
		$unzipped = unzip_file( $this->zip, $temp );
		if ( true !== $unzipped ) {
			return $unzipped instanceof WP_Error ? $unzipped : $this->error( 'staging' ); }
		$valid = ( $this->recheck )( $temp );
		if ( $valid instanceof WP_Error ) {
			return $valid; }
		$this->phase = 'staged';
		return $temp;
	}
	/**
	 * Bind the original native install arguments and destination.
	 *
	 * @param array            $args Original native operation arguments.
	 * @param Session_Upgrader $upgrader Original bound native upgrader instance.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	public function install_args( array $args, Session_Upgrader $upgrader ): true|WP_Error {
		if ( $upgrader !== $this->upgrader || ! $this->matches( $args['hook_extra'] ?? null ) || ( $args['source'] ?? null ) !== $this->working || ( $args['destination'] ?? null ) !== WP_PLUGIN_DIR || true !== ( $args['clear_destination'] ?? null ) || true !== ( $args['clear_working'] ?? null ) || ( $args['hook_extra']['temp_backup'] ?? null ) !== $this->backup ) {
			return $this->error( 'context' );
		}
		return true;
	}
	/**
	 * Verify the installed result before leaving the protected scope.
	 *
	 * @param mixed $result Native or scoped consumer result.
	 */
	public function installed( mixed $result ): void {
		if ( is_array( $result ) && 'copy_ready' === $this->phase ) {
			$this->phase = 'installed'; } }

	/**
	 * Bounded no-follow cleanup of this scope's private staging tree only.
	 *
	 * @param string $path Absolute caller-owned local path.
	 * @param int    $depth Current bounded traversal depth.
	 * @param int    $count Running count of visited filesystem nodes.
	 * @return bool Validated result or operation outcome.
	 */
	private function remove_tree( string $path, int $depth, int &$count ): bool {
		clearstatcache( true, $path );
		$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races.
		if ( false === $stat ) {
			return ! file_exists( $path ); }
		if ( 0 === $depth && 0040000 === ( $stat['mode'] & 0170000 ) && ( null === $this->working_stat || $stat['dev'] !== $this->working_stat['dev'] || $stat['ino'] !== $this->working_stat['ino'] ) ) {
			return false;
		}
		if ( ++$count > 5001 || $depth > 20 ) {
			return false;
		}
		if ( 0040000 !== ( $stat['mode'] & 0170000 ) ) {
			return @unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races. Unfilterable cleanup of the owned temporary node preserves the validated target path.
		}
		$dir = @opendir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races.
		if ( false === $dir ) {
			return false; }
		$ok = true;
		try {
			while ( false !== ( $name = readdir( $dir ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Bind each observed read exactly once beside its fail-closed loop predicate.
				if ( '.' !== $name && '..' !== $name && ! $this->remove_tree( $path . '/' . $name, $depth + 1, $count ) ) {
					$ok = false;
				}
			}
		} finally {
			closedir( $dir ); }
		return $ok && @rmdir( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Filesystem failures are checked explicitly; suppress path-bearing warnings from transient local races. Only the bounded owned local tree is removed after node-identity checks.
	}
	/**
	 * Create a fixed local error without exposing untrusted diagnostics.
	 *
	 * @param string $code Fixed local diagnostic suffix.
	 * @return WP_Error Validated result or operation outcome.
	 */
	private function error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_session_' . $code, __( 'The native plugin update session could not complete safely. Refresh before retrying; inspect any reported restoration or cleanup failure.', 'wordpress-github-updater' ) ); }
}
