<?php
/** Real ZIP unknown-main discovery without extraction or registration. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Installation\Package_Discovery;
require __DIR__ . '/support/install-package-environment.php';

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
