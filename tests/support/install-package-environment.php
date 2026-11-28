<?php
/** Real ZIP unknown-main discovery without extraction or registration. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\Installation\Release_Discovery;
use TenT\GitHubUpdater\Installation\Package_Discovery;
require __DIR__ . '/zip-environment.php';
foreach ( array( 'github/class-repository.php', 'github/class-release-tag.php', 'github/class-version-comparison.php', 'github/class-stable-releases.php', 'github/class-release-asset.php', 'registry/class-update-uri.php', 'packages/class-zip-contents.php', 'packages/class-plugin-headers.php', 'packages/class-packaged-plugin.php', 'installation/class-release-discovery.php', 'installation/class-package-discovery.php' ) as $file ) {
	require dirname( __DIR__, 2 ) . '/includes/' . $file;
}
function sanitize_url( $url ) { return trim( $url, ' ' ); }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
function is_wp_version_compatible( $required ) { return '' === $required || version_compare( '6.6', $required, '>=' ); }
function is_php_version_compatible( $required ) { return '' === $required || version_compare( '8.2', $required, '>=' ); }
function discovery_source( array $replace = array() ): string {
	$fields = $replace + array( 'Plugin Name' => 'Raw <b>Fixture</b>', 'Version' => '1.2', 'Update URI' => 'https://github.com/owner/repository', 'Requires at least' => '6.6', 'Requires PHP' => '8.2' );
	$text = "<?php\n/*\n";
	foreach ( $fields as $name => $value ) { $text .= $name . ': ' . $value . "\n"; }
	return $text . "*/\nthrow new RuntimeException('MUST_NOT_EXECUTE');\n";
}
function discover_package( array $entries ) {
	global $temporary, $release;
	file_put_contents( $temporary, zip_bytes( $entries ) ); clearstatcache( true, $temporary );
	$before = hash_file( 'sha256', $temporary );
	$result = Package_Discovery::check( $temporary, $release );
	assert_zip( $before === hash_file( 'sha256', $temporary ), 'ZIP unchanged after discovery' );
	return $result;
}
function discovery_failure( array $entries, string $code ): void {
	$result = discover_package( $entries );
	assert_zip( $result instanceof WP_Error && $result->code === $code, 'Expected ' . $code . ', got ' . ( $result instanceof WP_Error ? $result->code : 'success' ) );
}
set_error_handler( function ( $severity, $message, $file, $line ) { throw new ErrorException( $message, 0, $severity, $file, $line ); } );
$temporary = tempnam( sys_get_temp_dir(), '10t-discover-package-' );
$repo = Repository::from_url( 'https://github.com/owner/repository' );
$release = Release_Discovery::select( array( array( 'id' => 1, 'tag_name' => 'v1.2', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-11-28T12:00:00Z', 'assets' => array( array( 'id' => 10, 'name' => 'fixture.zip', 'state' => 'uploaded', 'size' => 1024, 'url' => 'https://api.github.com/repos/owner/repository/releases/assets/10', 'browser_download_url' => 'https://github.com/owner/repository/releases/download/v1.2/fixture.zip' ) ) ) ), $repo );
$main = array( 'name' => 'fixture/custom-entry.php', 'body' => discovery_source() );
