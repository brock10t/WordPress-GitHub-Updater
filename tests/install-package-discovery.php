<?php
/** Real ZIP unknown-main discovery without extraction or registration. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\GitHub\Repository;
use TenT\GitHubUpdater\Installation\Release_Discovery;
use TenT\GitHubUpdater\Installation\Package_Discovery;
require __DIR__ . '/support/zip-environment.php';
foreach ( array( 'github/class-repository.php', 'github/class-release-tag.php', 'github/class-version-comparison.php', 'github/class-stable-releases.php', 'github/class-release-asset.php', 'registry/class-update-uri.php', 'packages/class-zip-contents.php', 'packages/class-plugin-headers.php', 'packages/class-packaged-plugin.php', 'installation/class-release-discovery.php', 'installation/class-package-discovery.php' ) as $file ) {
	require dirname( __DIR__ ) . '/includes/' . $file;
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
try {
	foreach ( array( 0, 8 ) as $method ) {
		$result = discover_package( array( $main + array( 'method' => $method ), array( 'name' => 'fixture/lib/helper.php', 'body' => discovery_source() ) ) );
		assert_zip( $result instanceof Package_Discovery && 'fixture/custom-entry.php' === $result->registration->plugin_basename && 'repository' === $result->registration->repository_name && 'Raw <b>Fixture</b>' === $result->headers['Name'], 'Exact main differs from repository/root; raw headers retained, nested files not entry points' );
		try { $result->headers = array(); throw new RuntimeException( 'Mutable result' ); } catch ( Error $expected ) {}
	}
	$hidden = $main; $hidden['name'] = 'fixture/.hidden.php';
	discovery_failure( array( $hidden ), 'github_updater_install_package_identity' );
	$known = new TenT\GitHubUpdater\Registry\Registration( 'fixture/main.php', 'owner', 'repository' );
	assert_zip( ( new TenT\GitHubUpdater\Packages\Zip_Inspector() )->inspect( $temporary, $known ) instanceof WP_Error, 'Known-identity inspector still requires its exact main file' );
	discovery_failure( array( array( 'name' => 'fixture/lib/entry.php', 'body' => discovery_source() ) ), 'github_updater_install_package_identity' );
	discovery_failure( array( array( 'name' => 'fixture/no-plugin.php', 'body' => '<?php /* library */' ) ), 'github_updater_install_package_identity' );
	discovery_failure( array( $main, array( 'name' => 'fixture/second.php', 'body' => discovery_source() ) ), 'github_updater_install_package_identity' );
	discovery_failure( array( $main, array( 'name' => 'fixture/data.bin', 'body' => 'abc', 'method' => 0, 'local' => array( 'crc' => 0 ), 'central' => array( 'crc' => 0 ) ) ), 'github_updater_zip_content_crc' );
	foreach ( array( 'other/main.php', 'fixture/../escape.php', 'fixture/CON.php' ) as $name ) {
		$bad = $main; $bad['name'] = $name;
		$result = discover_package( array( $bad ) ); assert_zip( $result instanceof WP_Error, 'Wrong/unsafe archive root/path rejected' );
	}
	$bad = $main; $bad['external'] = 0120777 << 16;
	assert_zip( discover_package( array( $bad ) ) instanceof WP_Error, 'Symbolic link rejected by shared record gates' );
	discovery_failure( array( $main, $main ), 'github_updater_archive_collision' );
	foreach ( array( array( 'Version' => '1.3' ), array( 'Update URI' => '' ), array( 'Update URI' => 'https://github.com/owner/other' ), array( 'Requires PHP' => '8.3' ), array( 'Requires at least' => '6.7' ), array( 'Requires Plugins' => 'dependency' ) ) as $change ) {
		$bad = $main; $bad['body'] = discovery_source( $change );
		assert_zip( discover_package( array( $bad ) ) instanceof WP_Error, 'Full version/repository/runtime/dependency policy enforced after identity discovery' );
	}
	$helpers = array( $main );
	for ( $i = 0; $i < 63; ++$i ) { $helpers[] = array( 'name' => 'fixture/helper' . $i . '.php', 'body' => '<?php // helper' ); }
	assert_zip( discover_package( $helpers ) instanceof Package_Discovery, 'Exact64 root PHP prefix boundary supported' );
	$helpers[] = array( 'name' => 'fixture/extra.php', 'body' => '<?php // helper' );
	discovery_failure( $helpers, 'github_updater_zip_content_prefix_limit' );
	$bad = $main; $bad['body'] = str_repeat( 'x', 8192 ) . discovery_source();
	discovery_failure( array( $bad ), 'github_updater_install_package_identity' );
	echo "PASS: real stored/deflated unknown-main discovery, full non-main CRC validation, root/entrypoint ambiguity, shared path/type gates and exact known-identity/version/runtime checks; no extraction/execution.\n";
} finally { unlink( $temporary ); }
