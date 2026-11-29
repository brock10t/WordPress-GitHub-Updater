<?php
namespace TenT\GitHubUpdater\Installation { function time(): int { return $GLOBALS['service_now']; } }
namespace {
/** Offline composition: HTTP/cache/download/package/destination/review/authorization. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Installation\Review_Service;
use TenT\GitHubUpdater\Installation\Review_Result;
require __DIR__ . '/support/review-service-environment.php';
try {
	service_reset();
	$service_admin = false; service_error( preview_review(), 'github_updater_install_check_forbidden' ); $service_admin = true;
	$handoff_permissions['install_plugins'] = false; service_error( preview_review(), 'github_updater_install_check_forbidden' ); $handoff_permissions = array();
	service_error( $service->preview( $url, 'bad' ), 'github_updater_install_check_nonce' );
	assert_zip( array() === $http && array() === $options, 'Context/capability/nonce failures precede HTTP/storage' );
	$handoff_empty_releases = true;
	service_error( preview_review(), 'github_updater_install_no_releases' );
	$empty_calls = count( $http ); $handoff_empty_releases = false;
	assert_zip( preview_review() instanceof Review_Result && count( $http ) > $empty_calls, 'Explicit inspection refreshes a cached empty scan after release publication' );
	service_reset();
	$wp_filesystem = null;
	$preview = preview_review();
	assert_zip( $preview instanceof Review_Result && 1 === $service_fs_calls, 'Fresh preview initializes native direct filesystem before destination check' );
	service_reset(); $wp_filesystem = null; $service_fs_method = 'ftpext';
	service_error( preview_review(), 'github_updater_install_check_filesystem' );
	assert_zip( 1 === $service_fs_calls && array() === $options, 'Unsupported filesystem never connected and no review issued' );
	$service_fs_method = 'direct'; $service_fs_failure = true;
	service_error( preview_review(), 'github_updater_install_check_filesystem' );
	assert_zip( array() === $options, 'Failed initialization never issues review' );
	$service_fs_failure = false; service_reset();
	$preview = preview_review();
	assert_zip( $preview instanceof Review_Result && is_string( $preview->review->token ) && ! file_exists( $root . '/fixture' ), 'Preview issues only after complete inspection without installation' );
	$calls = count( $http ); $token = $preview->review->token;
	service_error( $service->confirm( $token, $preview_nonce ), 'github_updater_install_check_nonce' ); assert_zip( $calls === count( $http ), 'Confirmation nonce bound to token before HTTP/consumption' );
	$confirmed = confirm_review( $preview );
	assert_zip( $confirmed instanceof Review_Result && null === $confirmed->review->token && count( $http ) > $calls, 'Confirmation forces fresh scan/download and returns path-free restored view data' );
	$calls = count( $http ); service_error( confirm_review( $preview ), 'github_updater_install_review_missing' ); assert_zip( $calls === count( $http ), 'Replay rejected before network' );
	assert_zip( array() === $options && ! file_exists( $root . '/fixture' ), 'Consumed state gone; no registry or destination created' );

	service_reset(); $preview = preview_review(); $release['id'] = 2; $calls = count( $http );
	service_error( confirm_review( $preview ), 'github_updater_install_check_changed' );
	assert_zip( ! in_array( $release['assets'][0]['url'], array_slice( $http, $calls ), true ), 'Changed selection rejected before downloading unreviewed asset' );

	service_reset();
	$zip_body = zip_bytes( array( array( 'body' => $source, 'method' => 0 ) ) ); $release['assets'][0]['size'] = strlen( $zip_body );
	$preview = preview_review(); $prior_size = strlen( $zip_body );
	$zip_body = zip_bytes( array( array( 'body' => str_replace( 'Plugin Name: Fixture', 'Plugin Name: FixturX', $source ), 'method' => 0 ) ) );
	assert_zip( strlen( $zip_body ) === $prior_size, 'Republished ZIP keeps identical selected metadata and actual size' );
	service_error( confirm_review( $preview ), 'github_updater_install_check_changed' );

	service_reset(); $preview = preview_review(); $calls = count( $http );
	$service_session = 'another-session'; service_error( confirm_review( $preview ), 'github_updater_install_review_binding' ); $service_session = 'fixture-session';
	assert_zip( count( $http ) === $calls, 'Changed session stops confirmation before HTTP' );
	$handoff_http_observer = function ( $url, $args ) { $GLOBALS['service_now'] += 900; };
	service_error( confirm_review( $preview ), 'github_updater_install_check_changed' ); unset( $handoff_http_observer );
	assert_zip( array() === $options, 'Expiry during metadata retrieval cannot restore consumed review' );

	service_reset(); $preview = preview_review(); mkdir( $root . '/fixture' );
	service_error( confirm_review( $preview ), 'github_updater_install_destination_exists' ); rmdir( $root . '/fixture' );
	service_reset(); $handoff_http_observer = function ( $url, $args ) { if ( ! empty( $args['stream'] ) ) { $GLOBALS['handoff_permissions']['update_plugins'] = false; } };
	service_error( preview_review(), 'github_updater_install_check_forbidden' ); assert_zip( array() === $options, 'Capability loss after HTTP prevents review persistence' );
	unset( $handoff_http_observer ); $handoff_permissions = array();

	service_reset(); $preview = preview_review();
	$key = array_key_first( $cache ); $error = $cache[$key]; $error['kind'] = 'error'; unset( $error['releases'] );
	$error['created_at'] = time(); $error['expires_at'] = time() + 600;
	$error['error'] = array( 'code' => 'github_updater_api_rate_limited', 'message' => 'fixture', 'data' => array( 'retry_at' => time() + 600, 'retry_after' => 600 ) ); $cache[$key] = $error;
	$calls = count( $http ); service_error( confirm_review( $preview ), 'github_updater_api_rate_limited' ); assert_zip( $calls === count( $http ) && array() === $options, 'Forced confirmation honors cooldown and review remains consumed' );

	service_reset(); $multisite = true; $service_network_admin = false;
	service_error( preview_review(), 'github_updater_install_check_forbidden' ); $service_network_admin = true; $preview_nonce = 'nonce:' . Review_Service::preview_action();
	$handoff_permissions['manage_network_plugins'] = false; service_error( preview_review(), 'github_updater_install_check_forbidden' );
	$handoff_permissions = array(); assert_zip( preview_review() instanceof Review_Result, 'Authorized network-context composition works with storage doubles' );
	foreach ( $temps as $temp ) { assert_zip( ! file_exists( $temp ), 'All owned ZIP temps cleaned on success/failure' ); }
	assert_zip( array() === $wpdb->held && ! file_exists( $root . '/fixture' ), 'No held scopes or installed output' );
	echo "PASS: composed protected preview/confirmation, nonce/capability/context gates, forced refresh/cooldown, changed identity/bytes/destination, replay prevention and temporary cleanup; no installation.\n";
} finally {
	unlink( $zip ); unlink( $root . '/baseline/main.php' ); rmdir( $root . '/baseline' ); rmdir( $root );
}

}
