<?php
/**
 * Discover a new plugin's exact identity from fully validated ZIP contents.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\Packages\Packaged_Plugin;
use TenT\GitHubUpdater\Packages\Plugin_Headers;
use TenT\GitHubUpdater\Packages\Zip_Contents;
use TenT\GitHubUpdater\Registry\Registration;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Read-only discovery result, never an install permit or persisted registration. */
final readonly class Package_Discovery {
	/**
	 * Capture the discovered main-file identity and raw plugin headers.
	 *
	 * @param Registration $registration Immutable selected plugin identity.
	 * @param array        $headers Raw plugin headers to validate or escape when rendered.
	 */
	private function __construct(
		public Registration $registration,
		public array $headers
	) {}

	/**
	 * Caller retains protected stable local bytes across both bounded passes.
	 * First pass validates every raw record/payload before exposing prefixes.
	 * Second pass enforces the full known-identity package/header/runtime policy.
	 * No extraction, code execution, installation, registration or destination check.
	 *
	 * @param string            $path Absolute caller-owned local path.
	 * @param Release_Discovery $release Untrusted release metadata or validated selected release.
	 * @return self|WP_Error Validated result or operation outcome.
	 */
	public static function check( string $path, Release_Discovery $release ): self|WP_Error {
		$repository = Repository::from_url( $release->repository_url );
		if ( $repository instanceof WP_Error ) {
			return $repository;
		}
		$root     = substr( $release->asset->name, 0, -4 );
		$prefixes = ( new Zip_Contents() )->discovery_prefixes( $path, $root );
		if ( $prefixes instanceof WP_Error ) {
			return $prefixes;
		}
		$main = null;
		foreach ( $prefixes as $basename => $prefix ) {
			$headers = Plugin_Headers::parse( $prefix );
			if ( $headers instanceof WP_Error ) {
				return $headers;
			}
			if ( ! empty( $headers['Name'] ) ) {
				if ( null !== $main ) {
					return self::identity_error();
				}
				$main = $basename;
			}
		}
		if ( null === $main || str_starts_with( basename( $main ), '.' ) ) {
			return self::identity_error();
		}
		try {
			$registration = new Registration( $main, $repository->owner, $repository->name );
		} catch ( \InvalidArgumentException $exception ) {
			return self::identity_error();
		}
		$headers = ( new Packaged_Plugin() )->check( $path, $registration, $release->tag_name );
		return $headers instanceof WP_Error ? $headers : new self( $registration, $headers );
	}

	/**
	 * Create the fixed ambiguous-package identity diagnostic.
	 *
	 * @return WP_Error Validated result or operation outcome.
	 */
	private static function identity_error(): WP_Error {
		return new WP_Error( 'github_updater_install_package_identity', __( 'The package must declare exactly one plugin entry point in a PHP file directly inside its expected directory. No files were installed.', 'wordpress-github-updater' ) );
	}
}
