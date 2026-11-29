<?php
/**
 * Opt-in native read-only self metadata with mocked HTTP/process-local cache.
 * Usage: php tests/integration/native-self-update-metadata.php /absolute/wp-root
 */
$root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
if ( false === $root || ! is_file( $root . '/wp-load.php' ) ) {
 fwrite( STDERR, "Usage: php tests/integration/native-self-update-metadata.php /absolute/wp-root\n" ); exit( 2 );
}
define( 'DISABLE_WP_CRON', true );
require $root . '/wp-load.php';
if ( wp_using_ext_object_cache() ) { throw new RuntimeException( 'Fixture requires the default process-local object cache, not a persistent cache.' ); }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once dirname( __DIR__, 2 ) . '/includes/updates/class-self-update-metadata.php';
foreach ( array( 'registry/class-option-storage.php', 'registry/class-registry-lock.php', 'registry/class-registry.php', 'updates/class-update-metadata.php' ) as $file ) {
 require_once dirname( __DIR__, 2 ) . '/includes/' . $file;
}
$reader = new TenT\GitHubUpdater\Updates\Self_Update_Metadata();
$identity = $reader->identity();
$path = WP_PLUGIN_DIR . '/' . $identity->plugin_basename;
$headers = get_plugins()[ $identity->plugin_basename ] ?? null;
if ( ! is_array( $headers ) || $headers['UpdateURI'] !== $identity->repository_url || ! is_file( $path ) ) { throw new RuntimeException( 'Native updater headers must match configured identity.' ); }
// Append a nonzero component, so the synthetic release is newer than any valid baseline.
$version = $headers['Version'] . '.1';
$tag = 'v' . $version;
$snapshot = static fn() => serialize( array( get_option( 'wordpress_github_updater_registry' ), get_site_option( 'wordpress_github_updater_registry' ), get_option( 'active_plugins' ), get_site_option( 'active_sitewide_plugins' ), get_site_option( 'auto_update_plugins' ), hash_file( 'sha256', $path ) ) );
$before = $snapshot();
$requests = array();
$endpoint = 'https://api.github.com/repos/brock10t/wordpress-github-updater';
$http = static function ( $pre, $args, $url ) use ( &$requests, $endpoint, $tag ) {
 $requests[] = $url;
 if ( $endpoint === $url ) { $data = array( 'full_name'=>'brock10t/WordPress-GitHub-Updater', 'private'=>false ); }
 elseif ( $endpoint . '/releases?per_page=100&page=1' === $url ) {
  $data = array( array( 'id'=>1, 'tag_name'=>$tag, 'draft'=>false, 'prerelease'=>false, 'published_at'=>'2026-11-29T12:00:00Z', 'assets'=>array( array( 'id'=>101, 'name'=>'wordpress-github-updater.zip', 'state'=>'uploaded', 'size'=>123, 'url'=>$endpoint . '/releases/assets/101', 'browser_download_url'=>'https://github.com/brock10t/wordpress-github-updater/releases/download/' . $tag . '/wordpress-github-updater.zip' ) ) ) );
 } elseif ( $endpoint . '/releases?per_page=100&page=2' === $url ) { $data = array(); }
 else { throw new RuntimeException( 'Unexpected HTTP or package download.' ); }
 return array( 'response'=>array( 'code'=>200, 'message'=>'OK' ), 'headers'=>array( 'content-type'=>'application/json' ), 'body'=>wp_json_encode( $data ), 'cookies'=>array() );
};
add_filter( 'pre_http_request', $http, PHP_INT_MAX, 3 );
// Site-transient state goes to native's in-process cache only, not SQL.
wp_using_ext_object_cache( true );
try {
 $candidate = $reader->get();
 if ( ! $candidate instanceof TenT\GitHubUpdater\GitHub\Release_Candidate || $candidate->version !== $version || $candidate->plugin_basename !== $identity->plugin_basename || 3 !== count( $requests ) ) { throw new RuntimeException( 'Native composed self metadata failed.' ); }
 $offer = ( new TenT\GitHubUpdater\Updates\Update_Metadata() )->update( false, $headers, $identity->plugin_basename, array() );
 if ( ! is_array( $offer ) || ( $offer['version'] ?? null ) !== $version || ( $offer['package'] ?? null ) !== $endpoint . '/releases/assets/101' ) { throw new RuntimeException( 'Native built-in update adapter did not resolve self identity.' ); }
 $cached = $reader->get();
 if ( ! $cached instanceof TenT\GitHubUpdater\GitHub\Release_Candidate || 3 !== count( $requests ) ) { throw new RuntimeException( 'Native self metadata cache did not suppress HTTP.' ); }
} finally {
 wp_using_ext_object_cache( false );
 remove_filter( 'pre_http_request', $http, PHP_INT_MAX );
}
if ( $before !== $snapshot() ) { throw new RuntimeException( 'Native self metadata changed registry/source/activation/automatic-update state.' ); }
echo "PASS: native updater header discovery, composed self candidate and cache reuse with three mocked metadata requests; registry/source/activation/automatic-update state unchanged, no package download or replacement; native metadata adapter resolves built-in self identity.\n";
