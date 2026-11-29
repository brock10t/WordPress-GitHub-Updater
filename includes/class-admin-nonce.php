<?php
/**
 * Explicit site/network binding for native WordPress nonce actions.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Action naming only; native verification and capability checks remain mandatory. */
final class Admin_Nonce {
	/**
	 * Build a nonce action bound to the current site or network.
	 *
	 * @param string $purpose Operation-specific nonce purpose.
	 * @return string Validated result or operation outcome.
	 */
	public static function action( string $purpose ): string {
		return $purpose . ':' . ( is_multisite() ? 'network:' . get_current_network_id() : 'site:' . get_current_blog_id() );
	}
}
