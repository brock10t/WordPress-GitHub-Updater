<?php
/**
 * Built-in updater identity and metadata-only release checks.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Updates;

use TenT\GitHubUpdater\GitHub\Check_State;
use TenT\GitHubUpdater\GitHub\Release_Candidate;
use TenT\GitHubUpdater\GitHub\Release_Check;
use TenT\GitHubUpdater\Registry\Installed_Plugins;
use TenT\GitHubUpdater\Registry\Registration;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Unhooked: a candidate never grants native replacement permission. */
final class Self_Update_Metadata {
	/**
	 * Fixed installed identity; neither registry records nor headers choose its repository.
	 *
	 * @return Registration Validated result or operation outcome.
	 */
	public function identity(): Registration {
		require_once dirname( __DIR__ ) . '/registry/class-self-registration.php';
		return \TenT\GitHubUpdater\Registry\Self_Registration::get();
	}

	/**
	 * Read current installed prerequisites and complete cached release metadata.
	 * No registry reads/writes, downloads or native offers. External force callers
	 * own capabilities/nonces; force never overrides recorded server cooldowns.
	 *
	 * @param bool $force Bypass ordinary success/failure cache only.
	 * @return Release_Candidate|Check_State|WP_Error Metadata, never package approval.
	 */
	public function get( bool $force = false ): Release_Candidate|Check_State|WP_Error {
		$this->load();
		$identity  = $this->identity();
		$installed = new Installed_Plugins();
		$before    = $installed->get( $identity->plugin_basename );
		if ( $before instanceof WP_Error ) {
			return $before;
		}
		$result = ( new Release_Check() )->get( $identity, $force );
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		// HTTP callbacks may change installed state; do not return a stale comparison.
		$after = $installed->get( $identity->plugin_basename );
		if ( $after instanceof WP_Error ) {
			return $after;
		}
		if ( $after !== $before ) {
			return new WP_Error( 'github_updater_self_update_snapshot_changed', __( 'The installed updater headers changed during the release check. Refresh before retrying.', 'wordpress-github-updater' ) );
		}
		return $result;
	}

	/**
	 * Explicit concrete dependencies; loading performs no retrieval or hook registration.
	 */
	private function load(): void {
		foreach ( array(
			'registry/class-registration.php',
			'registry/class-installed-plugins.php',
			'registry/class-update-uri.php',
			'github/class-repository.php',
			'github/class-api-client.php',
			'github/class-stable-releases.php',
			'github/class-cached-releases.php',
			'github/class-release-tag.php',
			'github/class-version-comparison.php',
			'github/class-release-asset.php',
			'github/class-release-candidate.php',
			'github/class-release-selector.php',
			'github/class-check-state.php',
			'github/class-release-check.php',
		) as $file ) {
			require_once dirname( __DIR__ ) . '/' . $file;
		}
	}
}
