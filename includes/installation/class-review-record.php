<?php
/**
 * Versioned review identity and actor binding, without persistence or authorization.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

use TenT\GitHubUpdater\GitHub\Release_Asset;
use TenT\GitHubUpdater\GitHub\Release_Tag;
use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\GitHub\Version_Comparison;
use TenT\GitHubUpdater\Registry\Registration;
use TenT\GitHubUpdater\Registry\Update_URI;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** No stored ZIP path, raw session/token, permission grant or single-use guarantee. */
final readonly class Review_Record {
	public const SCHEMA_VERSION = 1;
	public const TTL            = 900;

	/**
	 * Capture private review data and its optional one-time display token.
	 *
	 * @param array       $record Current identity or actor-bound review snapshot.
	 * @param string|null $token Actor-bound single-use review token.
	 */
	private function __construct( private array $record, public ?string $token = null ) {}

	/**
	 * Caller supplies actual protected ZIP SHA-256 after package validation.
	 * Token is returned once in memory; only its hash appears in to_array().
	 * Callers still own capabilities/nonces and eventual locked consumption.
	 *
	 * @param Release_Discovery $release Untrusted release metadata or validated selected release.
	 * @param Package_Discovery $package Selected package, metadata or native package request.
	 * @param string            $sha256 Expected validated package SHA256 digest.
	 * @return self|WP_Error Validated result or operation outcome.
	 */
	public static function issue( Release_Discovery $release, Package_Discovery $package, string $sha256 ): self|WP_Error {
		$identity = self::identity( $release, $package, $sha256 );
		if ( $identity instanceof WP_Error ) {
			return $identity;
		}
		$actor = self::actor();
		if ( $actor instanceof WP_Error ) {
			return $actor;
		}
		$token = bin2hex( random_bytes( 32 ) );
		$now   = time();
		if ( $now < 0 || $now > PHP_INT_MAX - self::TTL ) {
			return self::invalid();
		}
		return new self(
			array(
				'schema_version' => self::SCHEMA_VERSION,
				'actor_id'       => $actor['actor_id'],
				'session_hash'   => $actor['session_hash'],
				'scope'          => $actor['scope'],
				'issued_at'      => $now,
				'expires_at'     => $now + self::TTL,
				'token_hash'     => hash( 'sha256', $token ),
				'identity'       => $identity,
			),
			$token
		);
	}

	/**
	 * Validate plain persisted data, not live selection, compatibility or permissions.
	 *
	 * @param array $record Current identity or actor-bound review snapshot.
	 * @return self|WP_Error Validated result or operation outcome.
	 */
	public static function from_array( array $record ): self|WP_Error {
		$keys = array( 'schema_version', 'actor_id', 'session_hash', 'scope', 'issued_at', 'expires_at', 'token_hash', 'identity' );
		if ( count( $record ) !== count( $keys ) || array_diff( $keys, array_keys( $record ) ) || self::SCHEMA_VERSION !== ( $record['schema_version'] ?? null )
			|| ! is_int( $record['actor_id'] ) || $record['actor_id'] <= 0
			|| ! self::digest( $record['session_hash'] ) || ! self::digest( $record['token_hash'] )
			|| ! is_string( $record['scope'] ) || ! preg_match( '/\A(?:site|network):[1-9][0-9]*\z/', $record['scope'] )
			|| ! is_int( $record['issued_at'] ) || ! is_int( $record['expires_at'] ) || $record['issued_at'] < 0
			|| $record['issued_at'] > PHP_INT_MAX - self::TTL || $record['expires_at'] !== $record['issued_at'] + self::TTL
			|| ! is_array( $record['identity'] ) || ! self::valid_identity( $record['identity'] ) ) {
			return self::invalid();
		}
		$record['identity'] = self::canonical( $record['identity'] );
		return new self( $record );
	}

	/**
	 * Export the value as plain data without granting update approval.
	 *
	 * @return array Validated result or operation outcome.
	 */
	public function to_array(): array {
		return $this->record;
	}

	/**
	 * Display/validation hint only; does not consume state or check capabilities.
	 *
	 * @return bool Validated result or operation outcome.
	 */
	public function is_current(): bool {
		$actor = self::actor();
		$now   = time();
		return ! $actor instanceof WP_Error && $now >= $this->record['issued_at'] && $now < $this->record['expires_at']
			&& $actor['actor_id'] === $this->record['actor_id'] && $actor['scope'] === $this->record['scope']
			&& hash_equals( $this->record['session_hash'], $actor['session_hash'] );
	}

	/**
	 * Token match is NOT a nonce, authentication or single-use storage operation.
	 *
	 * @param string $token Actor-bound single-use review token.
	 * @return bool Validated result or operation outcome.
	 */
	public function matches_token( string $token ): bool {
		return self::digest( $token ) && hash_equals( $this->record['token_hash'], hash( 'sha256', $token ) );
	}

	/**
	 * Compare fresh downstream identity/bytes exactly; never force HTTP or bypass cooldowns.
	 *
	 * @param Release_Discovery $release Untrusted release metadata or validated selected release.
	 * @param Package_Discovery $package Selected package, metadata or native package request.
	 * @param string            $sha256 Expected validated package SHA256 digest.
	 * @return bool Validated result or operation outcome.
	 */
	public function matches( Release_Discovery $release, Package_Discovery $package, string $sha256 ): bool {
		$identity = self::identity( $release, $package, $sha256 );
		return ! $identity instanceof WP_Error && $identity === $this->record['identity'];
	}

	/**
	 * Build the path-free release and packaged-plugin identity snapshot.
	 *
	 * @param Release_Discovery $release Untrusted release metadata or validated selected release.
	 * @param Package_Discovery $package Selected package, metadata or native package request.
	 * @param string            $sha256 Expected validated package SHA256 digest.
	 * @return array|WP_Error Validated result or operation outcome.
	 */
	private static function identity( Release_Discovery $release, Package_Discovery $package, string $sha256 ): array|WP_Error {
		$asset      = $release->asset;
		$identity   = array(
			'repository_url' => $release->repository_url,
			'release_id'     => $release->release_id,
			'tag_name'       => $release->tag_name,
			'version'        => $release->version,
			'asset'          => array(
				'id'           => $asset->id,
				'name'         => $asset->name,
				'size'         => $asset->size,
				'api_url'      => $asset->api_url,
				'download_url' => $asset->download_url,
			),
			'registration'   => $package->registration->to_array(),
			'zip_sha256'     => $sha256,
		);
		$repository = Repository::from_url( $release->repository_url );
		$version    = $package->headers['Version'] ?? null;
		if ( ! self::valid_identity( $identity ) || $repository instanceof WP_Error || ! is_string( $version )
			|| 0 !== Version_Comparison::compare( $release->tag_name, $version ) || true !== Update_URI::check( $package->headers, $repository ) ) {
			return self::invalid();
		}
		return self::canonical( $identity );
	}

	/**
	 * Whitelist and revalidate typed scalar pointers; never reconstruct a fabricated release scan.
	 *
	 * @param array $identity Exact expected plugin identity or package root.
	 * @return bool Validated result or operation outcome.
	 */
	private static function valid_identity( array $identity ): bool {
		$keys = array( 'repository_url', 'release_id', 'tag_name', 'version', 'asset', 'registration', 'zip_sha256' );
		if ( count( $identity ) !== count( $keys ) || array_diff( $keys, array_keys( $identity ) ) || ! is_string( $identity['repository_url'] )
			|| ! is_int( $identity['release_id'] ) || $identity['release_id'] <= 0 || ! is_string( $identity['tag_name'] ) || ! is_string( $identity['version'] )
			|| ! self::digest( $identity['zip_sha256'] ) || ! is_array( $identity['asset'] ) || ! is_array( $identity['registration'] ) ) {
			return false;
		}
		$repository = Repository::from_url( $identity['repository_url'] );
		try {
			$registration = Registration::from_array( $identity['registration'] );
		} catch ( \InvalidArgumentException $exception ) {
			return false;
		}
		$asset      = $identity['asset'];
		$asset_keys = array( 'id', 'name', 'size', 'api_url', 'download_url' );
		if ( $repository instanceof WP_Error || $repository->url !== $identity['repository_url']
			|| ( count( $registration->to_array() ) !== count( $identity['registration'] ) || array_diff( array_keys( $registration->to_array() ), array_keys( $identity['registration'] ) ) ) || $registration->repository_url !== $repository->url
			|| Release_Tag::normalize( $identity['tag_name'] ) !== $identity['version'] || count( $asset ) !== count( $asset_keys ) || array_diff( $asset_keys, array_keys( $asset ) ) ) {
			return false;
		}
		$checked = Release_Asset::discover(
			array(
				'tag_name' => $identity['tag_name'],
				'assets'   => array(
					array(
						'id'                   => $asset['id'],
						'name'                 => $asset['name'],
						'size'                 => $asset['size'],
						'state'                => 'uploaded',
						'url'                  => $asset['api_url'],
						'browser_download_url' => $asset['download_url'],
					),
				),
			),
			$repository
		);
		return ! $checked instanceof WP_Error && $checked->name === $registration->asset_name;
	}

	/**
	 * Stored associative-key order is not part of release identity.
	 *
	 * @param array $identity Exact expected plugin identity or package root.
	 * @return array Validated result or operation outcome.
	 */
	private static function canonical( array $identity ): array {
		ksort( $identity );
		ksort( $identity['asset'] );
		ksort( $identity['registration'] );
		return $identity;
	}

	/**
	 * Read the current authenticated actor used to bind reviews.
	 *
	 * @return array|WP_Error Validated result or operation outcome.
	 */
	private static function actor(): array|WP_Error {
		$id       = get_current_user_id();
		$session  = wp_get_session_token();
		$scope_id = is_multisite() ? get_current_network_id() : get_current_blog_id();
		if ( ! is_int( $id ) || $id <= 0 || ! is_string( $session ) || '' === $session || ! is_int( $scope_id ) || $scope_id <= 0 ) {
			return self::invalid();
		}
		return array(
			'actor_id'     => $id,
			'session_hash' => hash_hmac( 'sha256', $session, wp_salt( 'auth' ) ),
			'scope'        => ( is_multisite() ? 'network:' : 'site:' ) . $scope_id,
		);
	}

	/**
	 * Validate the stored package SHA256 digest format.
	 *
	 * @param mixed $value Input value to validate without normalization.
	 * @return bool Validated result or operation outcome.
	 */
	private static function digest( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/', $value );
	}

	/**
	 * Create the fixed malformed or corrupt-input diagnostic.
	 *
	 * @return WP_Error Validated result or operation outcome.
	 */
	private static function invalid(): WP_Error {
		return new WP_Error( 'github_updater_install_review_invalid', __( 'The installation review identity or session could not be verified. Inspect the repository again before confirming.', 'wordpress-github-updater' ) );
	}
}
