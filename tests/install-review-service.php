<?php
namespace TenT\GitHubUpdater\Installation { function time(): int { return $GLOBALS['service_now']; } }
namespace {
/** Offline composition: HTTP/cache/download/package/destination/review/authorization. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Installation\Review_Service;
use TenT\GitHubUpdater\Installation\Review_Result;
require __DIR__ . '/support/handoff-environment.php';
foreach ( array( 'release-discovery', 'package-discovery', 'destination-check', 'review-record', 'review-storage', 'review-result', 'review-service' ) as $file ) {
	require dirname( __DIR__ ) . '/includes/installation/class-' . $file . '.php';
}
function get_current_user_id() { return 17; }
function wp_get_session_token() { return $GLOBALS['service_session']; }
function wp_salt( $scheme ) { return 'fixture-only-salt'; }
function is_admin() { return $GLOBALS['service_admin']; }
function is_network_admin() { return $GLOBALS['service_network_admin']; }
function wp_verify_nonce( $nonce, $action ) { return $nonce === 'nonce:' . $action; }
function plugin_basename( $path ) { return basename( dirname( $path ) ) . '/' . basename( $path ); }
function delete_option( $key ) { unset( $GLOBALS['options'][$key] ); return true; }
function delete_site_option( $key ) { return delete_option( $key ); }
$service_now = 1800000000;
$service = new Review_Service(); $service_session = 'fixture-session'; $service_admin = true; $service_network_admin = false;
$preview_nonce = 'nonce:' . Review_Service::PREVIEW_NONCE;
$url = $record->repository_url;
rename( $root . '/fixture', $root . '/baseline' );
$baseline_release = $release; $baseline_zip = $zip_body;
function service_reset(): void {
	reset_handoff(); $GLOBALS['options'] = array(); $GLOBALS['plugins'] = array(); $GLOBALS['release'] = $GLOBALS['baseline_release']; $GLOBALS['zip_body'] = $GLOBALS['baseline_zip'];
	$GLOBALS['handoff_permissions'] = array(); unset( $GLOBALS['handoff_http_observer'] );
}
function preview_review() { return $GLOBALS['service']->preview( $GLOBALS['url'], $GLOBALS['preview_nonce'] ); }
function confirm_review( $preview ) { $token = $preview->review->token; return $GLOBALS['service']->confirm( $token, 'nonce:' . Review_Service::confirmation_action( $token ) ); }
function service_error( $value, string $code ): void {
	assert_zip( $value instanceof WP_Error && $value->get_error_code() === $code, 'Expected ' . $code . ', got ' . ( $value instanceof WP_Error ? $value->get_error_code() : 'success' ) );
}
try {
	service_reset();
	$service_admin = false; service_error( preview_review(), 'github_updater_install_check_forbidden' ); $service_admin = true;
	$handoff_permissions['install_plugins'] = false; service_error( preview_review(), 'github_updater_install_check_forbidden' ); $handoff_permissions = array();
	service_error( $service->preview( $url, 'bad' ), 'github_updater_install_check_nonce' );
	assert_zip( array() === $http && array() === $options, 'Context/capability/nonce failures precede HTTP/storage' );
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
	service_error( preview_review(), 'github_updater_install_check_forbidden' ); $service_network_admin = true;
	$handoff_permissions['manage_network_plugins'] = false; service_error( preview_review(), 'github_updater_install_check_forbidden' );
	$handoff_permissions = array(); assert_zip( preview_review() instanceof Review_Result, 'Authorized network-context composition works with storage doubles' );
	foreach ( $temps as $temp ) { assert_zip( ! file_exists( $temp ), 'All owned ZIP temps cleaned on success/failure' ); }
	assert_zip( array() === $wpdb->held && ! file_exists( $root . '/fixture' ), 'No held scopes or installed output' );
	echo "PASS: composed protected preview/confirmation, nonce/capability/context gates, forced refresh/cooldown, changed identity/bytes/destination, replay prevention and temporary cleanup; no installation.\n";
} finally {
	unlink( $zip ); unlink( $root . '/baseline/main.php' ); rmdir( $root . '/baseline' ); rmdir( $root );
}

}
