<?php
/** Shared protected preview fixtures; callers own teardown. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Installation\Review_Service;
require __DIR__ . '/handoff-environment.php';
foreach ( array( 'release-discovery', 'package-discovery', 'destination-check', 'review-record', 'review-storage', 'review-result', 'review-service' ) as $file ) {
	require dirname( __DIR__, 2 ) . '/includes/installation/class-' . $file . '.php';
}
function get_filesystem_method( $args, $context ) { return $GLOBALS['service_fs_method'] ?? 'direct'; }
function WP_Filesystem( $args = false, $context = false ) {
 $GLOBALS['service_fs_calls'] = ( $GLOBALS['service_fs_calls'] ?? 0 ) + 1;
 if ( $GLOBALS['service_fs_failure'] ?? false ) { return false; }
 $GLOBALS['wp_filesystem'] = new WP_Filesystem_Direct(); return true;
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
$preview_nonce = 'nonce:' . Review_Service::preview_action();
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
