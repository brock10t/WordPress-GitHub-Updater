<?php
/** Fixed built-in identity, never persisted as a registry entry. @package TenTGitHubUpdater */
namespace TenT\GitHubUpdater\Registry;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-registration.php';

final class Self_Registration {
	/** Repository and basename are configuration, never inferred from untrusted headers. */
	public static function get(): Registration {
		return new Registration( 'wordpress-github-updater/wordpress-github-updater.php', 'brock10t', 'wordpress-github-updater' );
	}
}
