<?php
/** Composed self metadata without registry storage, package I/O or native hooks. */
namespace TenT\GitHubUpdater\Registry {
 function get_plugins() {
  ++$GLOBALS['self_header_reads'];
  if ( isset( $GLOBALS['self_read_observer'] ) ) { ( $GLOBALS['self_read_observer'] )(); }
  return $GLOBALS['matrix_plugins'];
 }
}
namespace {
use TenT\GitHubUpdater\GitHub\Check_State;
use TenT\GitHubUpdater\GitHub\Release_Candidate;
use TenT\GitHubUpdater\Updates\Self_Update_Metadata;
require __DIR__ . '/support/metadata-environment.php';
require dirname( __DIR__ ) . '/includes/updates/class-self-update-metadata.php';
set_error_handler( function ( $severity, $message, $file, $line ) { throw new ErrorException( $message, 0, $severity, $file, $line ); } );
// Any accidental registry storage, mutation or native offer registration fails immediately.
function get_option( ...$args ) { throw new RuntimeException( 'Unexpected registry option read.' ); }
function get_site_option( ...$args ) { throw new RuntimeException( 'Unexpected registry network option read.' ); }
function update_option( ...$args ) { throw new RuntimeException( 'Unexpected option write.' ); }
function update_site_option( ...$args ) { throw new RuntimeException( 'Unexpected network option write.' ); }
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) { if ( 'requests-requests.before_parse' !== $hook ) { throw new RuntimeException( 'Unexpected native offer hook.' ); } $GLOBALS['http_test_hooks'][$hook][$priority][] = $callback; }
function add_action( ...$args ) { throw new RuntimeException( 'Unexpected native action hook.' ); }
$wpdb = new Lock_Database_Double();
$reader = new Self_Update_Metadata();
$identity = $reader->identity();
$basename = 'wordpress-github-updater/wordpress-github-updater.php';
$url = 'https://github.com/brock10t/wordpress-github-updater';
function self_release( string $tag = 'v0.2.0' ): array {
 $release = matrix_release( 1, $tag );
 $release['assets'][0]['name'] = 'wordpress-github-updater.zip';
 $release['assets'][0]['url'] = 'https://api.github.com/repos/brock10t/wordpress-github-updater/releases/assets/101';
 $release['assets'][0]['browser_download_url'] = 'https://github.com/brock10t/wordpress-github-updater/releases/download/' . $tag . '/wordpress-github-updater.zip';
 return $release;
}
function self_responses( array $releases ): array {
 $root = 'https://api.github.com/repos/brock10t/wordpress-github-updater';
 return array(
  array( $root, matrix_response( array( 'full_name'=>'brock10t/WordPress-GitHub-Updater', 'private'=>false ) ) ),
  array( $root . '/releases?per_page=100&page=1', matrix_response( $releases ) ),
  array( $root . '/releases?per_page=100&page=2', matrix_response( array() ) ),
 );
}
function self_reset( array $responses ): void {
 matrix_reset( $responses );
 $GLOBALS['matrix_plugins'] = array( $GLOBALS['basename'] => array( 'Name'=>'10T GitHub Updater', 'Version'=>'0.1.0', 'UpdateURI'=>$GLOBALS['url'] ) );
 $GLOBALS['self_header_reads'] = 0;
 unset( $GLOBALS['self_read_observer'] );
}
matrix_assert( $identity->plugin_basename === $basename && $identity->repository_url === $url && $identity->asset_name === 'wordpress-github-updater.zip', 'Pinned installed/repository/asset identity' );
self_reset( self_responses( array( self_release() ) ) );
$candidate = $reader->get();
matrix_assert( $candidate instanceof Release_Candidate && '0.2.0' === $candidate->version && $basename === $candidate->plugin_basename, 'Built-in identity selects an eligible metadata candidate without registry records' );
matrix_assert( $candidate->asset->name === 'wordpress-github-updater.zip' && 3 === count( $matrix_requests ), 'Only complete public metadata requests, no package download' );
$reader->get(); matrix_assert( 3 === count( $matrix_requests ), 'Warm self metadata uses ordinary success cache' );
$matrix_plugins[$basename]['Version'] = '0.2.0';
matrix_assert( 'no_update' === $reader->get()->status && 3 === count( $matrix_requests ), 'Fresh installed version re-compared against cached metadata' );
foreach ( array( ''=>'missing_update_uri', 'false'=>'disabled_update_uri', 'https://github.com/brock10t/wordpress-schedule-post-updates'=>'update_uri_mismatch', 'https://GitHub.com/brock10t/wordpress-github-updater'=>'update_uri_hostname_mismatch' ) as $header => $error ) {
 self_reset( array() ); $matrix_plugins[$basename]['UpdateURI'] = $header;
 matrix_error( $reader->get(), $error, 'blocked' ); matrix_assert( array() === $matrix_requests, 'Bad local header fails before HTTP' );
}
self_reset( array() ); $matrix_plugins[$basename]['Version'] = 'unknown';
matrix_error( $reader->get(), 'unsupported_installed_version', 'blocked' );
self_reset( array() ); $matrix_plugins['renamed/wordpress-github-updater.php'] = $matrix_plugins[$basename]; unset( $matrix_plugins[$basename] );
matrix_error( $reader->get(), 'plugin_not_installed', 'blocked' );
foreach ( array( array(), array( self_release( 'v0.1.0' ) ), array( self_release( 'v0.0.9' ) ) ) as $releases ) {
 self_reset( self_responses( $releases ) ); $result = $reader->get();
 matrix_assert( $result instanceof Check_State && ! $result->is_error() && $result->status === ( $releases ? 'no_update' : 'no_releases' ), 'Distinct successful empty/equal/older results' );
}
self_reset( self_responses( array( self_release() ) ) ); $matrix_responses[0][1] = matrix_response( array( 'full_name'=>'brock10t/another-repository', 'private'=>false ) );
matrix_error( $reader->get(), 'repository_identity_mismatch', 'blocked' );
$bad = self_release(); $bad['assets'][0]['name'] = 'wordpress-schedule-post-updates.zip';
self_reset( self_responses( array( $bad ) ) ); matrix_error( $reader->get(), 'release_asset_missing', 'blocked' );
self_reset( self_responses( array( self_release() ) ) ); $reader->get();
$matrix_responses = self_responses( array( self_release() ) ); $matrix_responses[2][1] = new WP_Error( 'http_request_failed', 'REMOTE_SECRET timeout' );
matrix_error( $reader->get( true ), 'api_timeout', 'unavailable' );
matrix_error( $reader->get(), 'api_timeout', 'unavailable' );
matrix_assert( 6 === count( $matrix_requests ), 'Forced failure cannot fall back to cached success' );
self_reset( array( array( 'https://api.github.com/repos/brock10t/wordpress-github-updater', matrix_response( array(), 429, array( 'retry-after'=>'120' ) ) ) ) );
matrix_error( $reader->get(), 'api_rate_limited', 'cooldown' );
matrix_error( $reader->get( true ), 'api_rate_limited', 'cooldown' );
matrix_assert( 1 === count( $matrix_requests ), 'Self metadata force honors recorded cooldown' );
foreach ( array( 'version', 'repository', 'removed' ) as $change ) {
 self_reset( self_responses( array( self_release() ) ) );
 $self_read_observer = static function () use ( $basename, $change ) {
  if ( 3 === $GLOBALS['self_header_reads'] ) {
   if ( 'version' === $change ) { $GLOBALS['matrix_plugins'][$basename]['Version'] = '0.3.0'; }
   if ( 'repository' === $change ) { $GLOBALS['matrix_plugins'][$basename]['UpdateURI'] = 'https://github.com/other/repo'; }
   if ( 'removed' === $change ) { unset( $GLOBALS['matrix_plugins'][$basename] ); }
  }
 };
 $result = $reader->get();
 matrix_assert( $result instanceof WP_Error && $result->get_error_code() === ( 'removed' === $change ? 'github_updater_plugin_not_installed' : 'github_updater_self_update_snapshot_changed' ), 'Changed installed state cannot return stale self candidate' );
}
// Identity must agree with the real bootstrap headers, not with arbitrary installed input.
$source = file_get_contents( dirname( __DIR__ ) . '/wordpress-github-updater.php' );
matrix_assert( str_contains( $source, ' * Update URI: ' . $url . "\n" ), 'Built-in identity agrees with configured bootstrap header' );
echo "PASS: pinned built-in self metadata, complete selection/cache/cooldown/forced failure, current headers and race rejection; no registry I/O, native offers or package downloads.\n";
}
