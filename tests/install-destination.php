<?php
/** Real filesystem new-install conflict checks with registry/discovery doubles. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Installation\Destination_Check;
use TenT\GitHubUpdater\Registry\Registration;
require __DIR__ . '/support/replacement-environment.php';
require dirname( __DIR__ ) . '/includes/installation/class-destination-check.php';
function plugin_basename( $path ) { return basename( dirname( $path ) ) . '/' . basename( $path ); }
$candidate = new Registration( 'new-plugin/custom.php', 'owner', 'new-repository' );
$gate = new Destination_Check();
function destination_run() {
	global $gate, $candidate, $options;
	$before = serialize( $options );
	$result = $gate->check( $candidate );
	assert_zip( serialize( $options ) === $before, 'No registry/activation/auto-update writes' );
	return $result;
}
function destination_error( string $code ): void {
	$result = destination_run();
	assert_zip( $result instanceof WP_Error && $result->code === $code, 'Expected ' . $code . ', got ' . ( $result instanceof WP_Error ? $result->code : 'success' ) );
}
$snapshot = $options;
try {
	foreach ( array( false, true ) as $multisite ) {
		$options = $snapshot;
		assert_zip( true === destination_run(), 'Absent destination/identity available with unrelated existing plugin (single/network storage doubles)' );
		foreach ( array(
			new Registration( 'new-plugin/custom.php', 'different', 'repository' ),
			new Registration( 'NEW-PLUGIN/CUSTOM.php', 'different', 'repository' ),
			new Registration( 'New-Plugin/another.php', 'different', 'repository' ),
			new Registration( 'orphan/main.php', 'OWNER', 'NEW-REPOSITORY' ),
		) as $conflict ) {
			$storage->save( array( $conflict->plugin_basename => $conflict ) );
			assert_zip( destination_run() instanceof WP_Error, 'Exact/case/directory/repository orphan registration conflicts reject without files' );
		}
		$options = $snapshot;
		$plugins['NEW-PLUGIN/other.php'] = array( 'Name' => 'Conflicting installed key' );
		destination_error( 'github_updater_install_destination_installed' ); unset( $plugins['NEW-PLUGIN/other.php'] );
		$plugins[$candidate->plugin_basename] = array(); destination_error( 'github_updater_install_destination_installed' ); unset( $plugins[$candidate->plugin_basename] );
		$before_candidate = $candidate;
		$candidate = new Registration( 'WordPress-GitHub-Updater/anything.php', 'owner', 'self' );
		destination_error( 'github_updater_self_registration_reserved' ); $candidate = $before_candidate;
		$options['wordpress_github_updater_registry'] = array( 'schema_version' => 99 );
		assert_zip( destination_run() instanceof WP_Error, 'Unreadable registry fails closed' ); $options = $snapshot;
	}
	$multisite = false;
	$path = $root . '/new-plugin';
	mkdir( $path ); destination_error( 'github_updater_install_destination_exists' ); assert_zip( is_dir( $path ), 'Empty directory preserved' ); rmdir( $path );
	file_put_contents( $path, 'unrelated' ); destination_error( 'github_updater_install_destination_exists' ); assert_zip( 'unrelated' === file_get_contents( $path ), 'Non-plugin file preserved' ); unlink( $path );
	mkdir( $root . '/New-Plugin' ); destination_error( 'github_updater_install_destination_exists' ); rmdir( $root . '/New-Plugin' );
	symlink( $root . '/missing', $path ); destination_error( 'github_updater_install_destination_exists' ); assert_zip( is_link( $path ), 'Dangling symlink preserved' ); unlink( $path );
	symlink( $root . '/fixture', $path ); destination_error( 'github_updater_install_destination_exists' ); unlink( $path );
	$filesystem = $wp_filesystem; $wp_filesystem = null; destination_error( 'github_updater_install_destination_filesystem' ); $wp_filesystem = $filesystem;
	$filesystem->method = 'ftpext'; destination_error( 'github_updater_install_destination_filesystem' ); $filesystem->method = 'direct';
	rename( $root, $root . '-real' ); symlink( $root . '-real', $root );
	try { destination_error( 'github_updater_install_destination_root' ); } finally { unlink( $root ); rename( $root . '-real', $root ); }
	for ( $i = 0; $i < Destination_Check::MAX_ROOT_ENTRIES - 1; ++$i ) { touch( $root . '/node' . $i ); }
	try {
		assert_zip( true === destination_run(), 'Exact root enumeration limit accepted' );
		touch( $root . '/overflow' ); destination_error( 'github_updater_install_destination_root' ); unlink( $root . '/overflow' );
	} finally { for ( $i = 0; $i < Destination_Check::MAX_ROOT_ENTRIES - 1; ++$i ) { unlink( $root . '/node' . $i ); } }
	assert_zip( true === destination_run() && ! file_exists( $path ), 'Fresh success creates no destination or reservation' );
	assert_zip( ! in_array( true, $clean_calls, true ), 'Refresh discovery without clearing native update offers' );
	echo "PASS: new-install registry/orphan/repository/self/installed conflicts, absent canonical destination, existing/case/file/link preservation, direct filesystem and bounded root checks; no mutations (network storage doubled).\n";
} finally {
	unlink( $zip ); unlink( $root . '/fixture/main.php' ); rmdir( $root . '/fixture' ); rmdir( $root );
}
