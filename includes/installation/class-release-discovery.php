<?php
/**
 * Pure metadata discovery for a repository URL installation.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

use TenT\GitHubUpdater\GitHub\Release_Asset;
use TenT\GitHubUpdater\GitHub\Release_Tag;
use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\GitHub\Stable_Releases;
use TenT\GitHubUpdater\GitHub\Version_Comparison;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Explicitly loaded/unhooked; no installed state, HTTP, downloads or approval. */
final readonly class Release_Discovery {
	private function __construct(
		public string $repository_url,
		public int $release_id,
		public string $tag_name,
		public string $version,
		public Release_Asset $asset
	) {}

	/**
	 * Caller supplies a completed public scan from Stable/Cached_Releases.
	 * Revalidate every candidate; no artificial installed-version baseline.
	 * This pointer does not establish ZIP root/main identity or installability.
	 */
	public static function select( array $releases, Repository $repository ): self|WP_Error {
		$validated = Stable_Releases::validate_candidates( $releases );
		if ( $validated instanceof WP_Error ) {
			return $validated;
		}
		if ( array() === $validated ) {
			return new WP_Error( 'github_updater_install_no_releases', __( 'The completed check found no stable published releases to install.', 'wordpress-github-updater' ) );
		}
		$best = null;
		$ambiguous = false;
		$best_version = '';
		foreach ( $validated as $release ) {
			$version = Release_Tag::normalize( $release['tag_name'] );
			if ( $version instanceof WP_Error ) {
				return $version;
			}
			$comparison = null === $best ? 1 : Version_Comparison::compare( $release['tag_name'], $best['tag_name'] );
			if ( $comparison instanceof WP_Error ) {
				return $comparison;
			}
			if ( $comparison > 0 ) {
				$best = $release;
				$best_version = $version;
				$ambiguous = false;
			} elseif ( 0 === $comparison ) {
				$ambiguous = true;
			}
		}
		if ( $ambiguous ) {
			return new WP_Error( 'github_updater_install_version_ambiguous', __( 'Multiple releases represent the highest numeric version. Resolve the ambiguity before installing.', 'wordpress-github-updater' ) );
		}
		$asset = Release_Asset::discover( $best, $repository );
		if ( $asset instanceof WP_Error ) {
			return $asset;
		}
		return new self( $repository->url, $best['id'], $best['tag_name'], $best_version, $asset );
	}
}
