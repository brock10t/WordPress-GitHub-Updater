<?php
/**
 * Explicit managed-plugin registry operations.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Registry;

use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\GitHub\Release_Tag;
use TenT\GitHubUpdater\GitHub\Version_Comparison;
use TenT\GitHubUpdater\Updates\Upgrade_Lock;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates persistence, installed identity and repository/header checks.
 *
 * HTTP action handlers must additionally enforce context and verify nonces.
 */
final class Registry {
	/**
	 * Compose the concrete registry components without a dependency container.
	 *
	 * @param Option_Storage    $storage Registry persistence.
	 * @param Installed_Plugins $installed Installed-plugin discovery.
	 * @param Registry_Lock     $lock Mutation coordination.
	 */
	public function __construct(
		private readonly Option_Storage $storage = new Option_Storage(),
		private readonly Installed_Plugins $installed = new Installed_Plugins(),
		private readonly Registry_Lock $lock = new Registry_Lock()
	) {}

	/**
	 * Read explicit records, including records whose plugins have been removed.
	 *
	 * @return array<string, Registration>|WP_Error
	 */
	public function all(): array|WP_Error {
		return $this->storage->load();
	}

	/**
	 * Look up an exact registered basename; this does not authorize an update.
	 *
	 * @param string $basename Canonical registered basename.
	 * @return Registration|WP_Error
	 */
	public function get( string $basename ): Registration|WP_Error {
		$records = $this->all();
		if ( $records instanceof WP_Error ) {
			return $records;
		}

		return $records[ $basename ] ?? $this->not_registered();
	}

	/**
	 * Read-only availability for a prospective identity; no installation approval.
	 * Includes orphan registrations. Caller owns fresh installed/disk inspection,
	 * capabilities and repeating this check under coordination before mutation.
	 *
	 * @param Registration $candidate Selected immutable release metadata.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	public function check_new_registration( Registration $candidate ): true|WP_Error {
		$updater = plugin_basename( dirname( __DIR__, 2 ) . '/wordpress-github-updater.php' );
		if ( strtolower( $candidate->plugin_slug ) === strtolower( dirname( $updater ) ) ) {
			return new WP_Error( 'github_updater_self_registration_reserved', __( 'GitHub Updater uses separate built-in self-update registration when its repository is configured.', 'wordpress-github-updater' ) );
		}
		$records = $this->all();
		if ( $records instanceof WP_Error ) {
			return $records;
		}
		if ( isset( $records[ $candidate->plugin_basename ] ) ) {
			return new WP_Error( 'github_updater_plugin_already_registered', __( 'This plugin is already registered. Remove its registration explicitly before associating it again.', 'wordpress-github-updater' ) );
		}
		return $this->find_conflict( $candidate, $records );
	}

	/**
	 * Coordinate future installation completion under an already-owned tree lease.
	 *
	 * Consumer owns validated absent destination, protected ZIP, native copying,
	 * installed-byte verification and cleanup INSIDE this callback. Receives an
	 * expiring complete() and state() probe. No HTTP action or copy permit.
	 * state() distinguishes absent/registered/uncertain so failed completion must
	 * never cause deletion underneath a potentially persisted registration.
	 * Concrete lock/version dependencies must be explicitly loaded by consumers.
	 *
	 * @param Registration $expected Expected identity or validation snapshot.
	 * @param string       $tag Original selected stable release tag.
	 * @param Upgrade_Lock $tree Tree for the current operation.
	 * @param callable     $consume Synchronous consumer within the protected resource lifetime.
	 * @return mixed Validated result or operation outcome.
	 */
	public function with_installation( Registration $expected, string $tag, Upgrade_Lock $tree, callable $consume ): mixed {
		$permission = $this->installation_permission();
		if ( $permission instanceof WP_Error ) {
			return $permission;
		}
		$version = Release_Tag::normalize( $tag );
		if ( $version instanceof WP_Error ) {
			return $version;
		}
		if ( ! $tree->is_owned() ) {
			return $this->installation_error( 'ownership' );
		}
		return $this->lock->run(
			function () use ( $expected, $tag, $tree, $consume ) {
				$owns = fn() => $tree->is_owned() && $this->lock->is_owned();
				if ( ! $owns() ) {
						return $this->installation_error( 'ownership' );
				}
				$available = $this->check_new_registration( $expected );
				if ( $available instanceof WP_Error ) {
					return $available;
				}
				$this->refresh_installed();
				foreach ( $this->installed->all() as $basename => $headers ) {
					if ( strtolower( dirname( $basename ) ) === strtolower( $expected->plugin_slug ) ) {
						return $this->installation_error( 'installed' );
					}
				}
				$permission = $this->installation_permission();
				if ( $permission instanceof WP_Error || ! $owns() ) {
					return $permission instanceof WP_Error ? $permission : $this->installation_error( 'ownership' );
				}
				$active    = true;
				$attempted = false;
				$completed = false;
				$state     = function () use ( &$active, $owns, $expected ) {
					if ( ! $active || ! $owns() ) {
						return 'uncertain';
					}
					$this->refresh_registry();
					$records = $this->all();
					if ( $records instanceof WP_Error || ! $owns() ) {
						return 'uncertain';
					}
					if ( ! isset( $records[ $expected->plugin_basename ] ) ) {
						// Another identity in the same directory/repository also prevents cleanup.
						return true === $this->check_new_registration( $expected ) && $owns() ? 'absent' : 'uncertain';
					}
					return $records[ $expected->plugin_basename ]->to_array() === $expected->to_array() ? 'registered' : 'uncertain';
				};
				$complete  = function () use ( &$active, &$attempted, &$completed, $owns, $expected, $tag, $state ) {
					if ( ! $active || $attempted || ! $owns() ) {
						return $this->installation_error( 'ownership' );
					}
					$attempted  = true;
					$permission = $this->installation_permission();
					if ( $permission instanceof WP_Error ) {
						return $permission;
					}
					$this->refresh_installed();
					$headers = $this->installed->get( $expected->plugin_basename );
					if ( $headers instanceof WP_Error ) {
						return $headers;
					}
					$comparison = Version_Comparison::compare( $tag, is_string( $headers['Version'] ?? null ) ? $headers['Version'] : '' );
					if ( $comparison instanceof WP_Error || 0 !== $comparison ) {
						return $this->installation_error( 'version' );
					}
					if ( ! $owns() ) {
						return $this->installation_error( 'ownership' );
					}
					// Reuse strict native identity/header/conflict validation without reacquiring lock.
					$result = $this->register_locked( $expected->plugin_basename, $expected->repository_url, false, $owns );
					if ( ! $owns() || 'registered' !== $state() ) {
						return $this->installation_error( 'completion' );
					}
					if ( $result instanceof WP_Error ) {
						return $result;
					}
					$completed = true;
					return $result;
				};
				try {
						$result = $consume( $complete, $state );
					if ( ! $owns() ) {
						return $this->installation_error( 'ownership' );
					}
					if ( $result instanceof WP_Error ) {
						return $result;
					}
					return $completed && 'registered' === $state() ? $result : $this->installation_error( 'completion' );
				} finally {
					$active = false;
				}
			}
		);
	}

	/**
	 * Require the current installation context and capabilities.
	 *
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	private function installation_permission(): true|WP_Error {
		$permission = $this->authorize_mutation();
		return $permission instanceof WP_Error ? $permission : ( current_user_can( 'install_plugins' ) ? true : $this->installation_error( 'forbidden' ) );
	}

	/**
	 * Refresh native discovery before reading installed plugin headers.
	 */
	private function refresh_installed(): void {
		if ( ! function_exists( 'wp_clean_plugins_cache' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
	}

	/**
	 * Refresh local option snapshots before reading registry state.
	 */
	private function refresh_registry(): void {
		if ( is_multisite() ) {
			$id = get_current_network_id();
			wp_cache_delete( $id . ':' . Option_Storage::OPTION_NAME, 'site-options' );
			wp_cache_delete( $id . ':notoptions', 'site-options' );
		} else {
			wp_cache_delete( Option_Storage::OPTION_NAME, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
	}

	/**
	 * Create a conservative installation-result diagnostic.
	 *
	 * @param string $code Fixed local diagnostic suffix.
	 * @return WP_Error Validated result or operation outcome.
	 */
	private function installation_error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_install_registry_' . $code, __( 'Installation registration could not be safely completed. Inspect installed files and registry state before retrying; completion may be uncertain.', 'wordpress-github-updater' ) );
	}

	/**
	 * Explicitly associate an installed plugin with a validated repository URL.
	 *
	 * Missing headers permit a pending record; all other incompatibilities fail.
	 * Call check_update_uri() after success to display pending-header guidance.
	 *
	 * @param string $basename Exact installed plugin basename.
	 * @param string $repository_url Administrator-supplied GitHub repository URL.
	 * @param bool   $allow_pending Permit a missing-header pending registration.
	 * @return Registration|WP_Error
	 */
	public function register( string $basename, string $repository_url, bool $allow_pending = true ): Registration|WP_Error {
		$permission = $this->authorize_mutation();
		if ( $permission instanceof WP_Error ) {
			return $permission;
		}
		return $this->lock->run( fn() => $this->register_locked( $basename, $repository_url, $allow_pending ) );
	}

	/**
	 * Validate against the latest snapshot while holding the mutation lock.
	 *
	 * @param string        $basename Exact installed basename.
	 * @param string        $repository_url Selected GitHub URL.
	 * @param bool          $allow_pending Permit a missing-header pending registration.
	 * @param callable|null $owns Owns for the current operation.
	 * @return Registration|WP_Error
	 */
	private function register_locked( string $basename, string $repository_url, bool $allow_pending, ?callable $owns = null ): Registration|WP_Error {
		$updater = plugin_basename( dirname( __DIR__, 2 ) . '/wordpress-github-updater.php' );
		if ( strtolower( dirname( $basename ) ) === strtolower( dirname( $updater ) ) ) {
			return new WP_Error( 'github_updater_self_registration_reserved', __( 'GitHub Updater uses separate built-in self-update registration when its repository is configured.', 'wordpress-github-updater' ) );
		}
		$headers = $this->installed->get( $basename );
		if ( $headers instanceof WP_Error ) {
			return $headers;
		}
		$repository = Repository::from_url( $repository_url );
		if ( $repository instanceof WP_Error ) {
			return $repository;
		}
		$compatibility = Update_URI::check( $headers, $repository );
		if ( $compatibility instanceof WP_Error && ( ! $allow_pending || 'github_updater_missing_update_uri' !== $compatibility->get_error_code() ) ) {
			return $compatibility;
		}
		$records = $this->all();
		if ( $records instanceof WP_Error ) {
			return $records;
		}
		if ( isset( $records[ $basename ] ) ) {
			return new WP_Error( 'github_updater_plugin_already_registered', __( 'This plugin is already registered. Remove its registration explicitly before associating it again.', 'wordpress-github-updater' ) );
		}

		$record   = new Registration( $basename, $repository->owner, $repository->name );
		$conflict = $this->find_conflict( $record, $records );
		if ( $conflict instanceof WP_Error ) {
			return $conflict;
		}
		$conflict = $this->check_installed_directory( $record );
		if ( $conflict instanceof WP_Error ) {
			return $conflict;
		}
		$records[ $basename ] = $record;
		if ( null !== $owns ) {
			$permission = $this->installation_permission();
			if ( $permission instanceof WP_Error || ! $owns() ) {
				return $permission instanceof WP_Error ? $permission : $this->installation_error( 'ownership' );
			}
		}
		$saved = $this->storage->save( $records );

		if ( $saved instanceof WP_Error ) {
			return $saved; }
		$invalidated = $this->invalidate_update_cache();
		return $invalidated instanceof WP_Error ? $invalidated : $record;
	}

	/**
	 * Recompute current header compatibility; never persist readiness flags.
	 *
	 * @param string $basename Canonical registered basename.
	 * @return true|WP_Error
	 */
	public function check_update_uri( string $basename ): true|WP_Error {
		$record = $this->get( $basename );
		if ( $record instanceof WP_Error ) {
			return $record;
		}
		$headers = $this->installed->get( $basename );
		if ( $headers instanceof WP_Error ) {
			return $headers;
		}
		$repository = Repository::from_url( $record->repository_url );
		if ( $repository instanceof WP_Error ) {
			return $repository;
		}

		$records = $this->all();
		if ( $records instanceof WP_Error ) {
			return $records;
		}
		$conflict = $this->find_conflict( $record, $records, true );
		if ( $conflict instanceof WP_Error ) {
			return $conflict;
		}
		$conflict = $this->check_installed_directory( $record );
		if ( $conflict instanceof WP_Error ) {
			return $conflict;
		}

		return Update_URI::check( $headers, $repository );
	}

	/**
	 * Remove only a registry record, even if its plugin is no longer installed.
	 *
	 * @param string $basename Exact registered basename.
	 * @return true|WP_Error
	 */
	public function remove( string $basename ): true|WP_Error {
		$permission = $this->authorize_mutation();
		if ( $permission instanceof WP_Error ) {
			return $permission;
		}
		return $this->lock->run(
			function () use ( $basename ) {
				$records = $this->all();
				if ( $records instanceof WP_Error ) {
					return $records;
				}
				if ( ! isset( $records[ $basename ] ) ) {
					return $this->not_registered();
				}

				unset( $records[ $basename ] );
				$saved = $this->storage->save( $records );
				return $saved instanceof WP_Error ? $saved : $this->invalidate_update_cache();
			}
		);
	}

	/**
	 * Save has already happened; a failure here must never trigger blind rollback.
	 *
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	private function invalidate_update_cache(): true|WP_Error {
		delete_site_transient( 'update_plugins' );
		return false === get_site_transient( 'update_plugins' ) ? true : new WP_Error(
			'github_updater_registry_update_cache_clear_failed',
			__( 'The registry changed, but WordPress’s plugin-update cache could not be cleared. The saved registry change was not rolled back. Refresh the registry and inspect current update offers before retrying.', 'wordpress-github-updater' )
		);
	}

	/**
	 * Enforce one plugin identity and directory per normalized repository.
	 *
	 * @param Registration                $candidate Candidate or existing record.
	 * @param array<string, Registration> $records Current persisted snapshot.
	 * @param bool                        $skip_self Ignore exact self for readiness.
	 * @return true|WP_Error
	 */
	private function find_conflict( Registration $candidate, array $records, bool $skip_self = false ): true|WP_Error {
		require_once __DIR__ . '/class-self-registration.php';
		$self       = Self_Registration::get();
		$repository = Repository::from_url( $candidate->repository_url );
		if ( strtolower( $candidate->plugin_slug ) === $self->plugin_slug || ( $repository instanceof Repository && $repository->url === $self->repository_url ) ) {
			return new WP_Error( 'github_updater_self_registration_reserved', __( 'The updater’s directory and repository are reserved for built-in self-updates. No registration was changed.', 'wordpress-github-updater' ) );
		}

		if ( $repository instanceof WP_Error ) {
			return $repository;
		}
		foreach ( $records as $existing ) {
			if ( $skip_self && $existing->plugin_basename === $candidate->plugin_basename ) {
				continue;
			}
			if ( strtolower( $existing->plugin_basename ) === strtolower( $candidate->plugin_basename ) ) {
				return new WP_Error( 'github_updater_plugin_identity_conflict', __( 'A registration already uses this plugin basename with different letter case. Remove the conflicting registration explicitly.', 'wordpress-github-updater' ) );
			}
			if ( strtolower( $existing->plugin_slug ) === strtolower( $candidate->plugin_slug ) ) {
				return $this->directory_conflict();
			}
			$existing_repository = Repository::from_url( $existing->repository_url );
			if ( $existing_repository instanceof WP_Error ) {
				return $existing_repository;
			}
			if ( $existing_repository->url === $repository->url ) {
				return new WP_Error( 'github_updater_repository_already_registered', __( 'This GitHub repository is already assigned to another plugin. Version 1 supports one managed plugin per repository.', 'wordpress-github-updater' ) );
			}
		}

		return true;
	}

	/**
	 * Do not replace a directory containing another ordinary plugin entry point.
	 *
	 * @param Registration $candidate Managed directory identity.
	 * @return true|WP_Error
	 */
	private function check_installed_directory( Registration $candidate ): true|WP_Error {
		foreach ( $this->installed->all() as $basename => $headers ) {
			if ( $basename !== $candidate->plugin_basename && strtolower( dirname( $basename ) ) === strtolower( $candidate->plugin_slug ) ) {
				return $this->directory_conflict();
			}
		}

		return true;
	}

	/**
	 * Create the fixed shared-directory identity diagnostic.
	 *
	 * @return WP_Error
	 */
	private function directory_conflict(): WP_Error {
		return new WP_Error( 'github_updater_plugin_directory_conflict', __( 'This directory is shared by multiple plugin identities. Version 1 cannot manage it safely; no registration was changed.', 'wordpress-github-updater' ) );
	}

	/**
	 * Protect internal mutations as well as future administrative action routes.
	 *
	 * @return true|WP_Error
	 */
	private function authorize_mutation(): true|WP_Error {
		if ( ! current_user_can( 'update_plugins' ) || ( is_multisite() && ! current_user_can( 'manage_network_plugins' ) ) ) {
			return new WP_Error( 'github_updater_registry_forbidden', __( 'You do not have permission to manage GitHub plugin registrations.', 'wordpress-github-updater' ) );
		}

		return true;
	}

	/**
	 * Report failed exact lookups without reflecting untrusted identifiers.
	 *
	 * @return WP_Error
	 */
	private function not_registered(): WP_Error {
		return new WP_Error( 'github_updater_plugin_not_registered', __( 'No GitHub registration exists for that exact plugin basename.', 'wordpress-github-updater' ) );
	}
}
