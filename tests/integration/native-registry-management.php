<?php
/**
 * Opt-in read-only native management rendering on an isolated single-site tree.
 * Usage: php tests/integration/native-registry-management.php /absolute/disposable/wp [render|check|audit]
 * Uses real DB reads for existing state snapshots; no registry/user/plugin writes.
 *
 * @package TenTGitHubUpdater
 */
$mode = $argv[2] ?? 'render';
$wordpress_root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
if ( ! in_array( $mode, array( 'render', 'check', 'audit' ), true ) || false === $wordpress_root || ! is_file( $wordpress_root . '/wp-load.php' ) || ! is_file( $wordpress_root . '/wp-config.php' ) ) {
 fwrite( STDERR, "Usage: php tests/integration/native-registry-management.php /absolute/disposable/wp [render|check|audit]\n" );
 exit( 2 );
}
$fixture = sys_get_temp_dir() . '/10t-management-' . bin2hex( random_bytes( 6 ) );
function erase_management_fixture( string $path ): void {
 if ( is_link( $path ) || ! is_dir( $path ) ) { if ( file_exists( $path ) || is_link( $path ) ) { unlink( $path ); } return; }
 foreach ( scandir( $path ) as $entry ) { if ( '.' !== $entry && '..' !== $entry ) { erase_management_fixture( $path . '/' . $entry ); } }
 rmdir( $path );
}
mkdir( $fixture );
register_shutdown_function( static function () use ( $fixture ) { erase_management_fixture( $fixture ); } );
foreach ( array( '/core', '/content', '/content/plugins' ) as $directory ) { mkdir( $fixture . $directory ); }
foreach ( array( 'wp-admin', 'wp-includes', 'wp-settings.php' ) as $entry ) { symlink( $wordpress_root . '/' . $entry, $fixture . '/core/' . $entry ); }
file_put_contents( $fixture . '/core/wp-config.php', '<?php require ' . var_export( $wordpress_root . '/wp-config.php', true ) . ';' );
define( 'ABSPATH', $fixture . '/core/' );
define( 'WP_ADMIN', true );
define( 'WP_CONTENT_DIR', $fixture . '/content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'DISABLE_WP_CRON', true );
require $wordpress_root . '/wp-load.php';
if ( is_multisite() ) { throw new RuntimeException( 'Single-site fixture only; no real Multisite evidence.' ); }
wp_using_ext_object_cache( true );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
foreach ( array( 'github/class-repository.php', 'registry/class-registration.php', 'registry/class-option-storage.php', 'registry/class-installed-plugins.php', 'registry/class-update-uri.php', 'registry/class-registry-lock.php', 'registry/class-registry.php', 'admin/class-registry-page.php' ) as $file ) { require_once dirname( __DIR__, 2 ) . '/includes/' . $file; }
$before = array( get_option( 'wordpress_github_updater_registry' ), get_option( 'active_plugins' ), get_option( 'auto_update_plugins' ) );
$admins = get_users( array( 'role' => 'administrator', 'number' => 1 ) );
if ( ! $admins ) { throw new RuntimeException( 'Fixture administrator required.' ); }
wp_set_current_user( $admins[0]->ID );
$headers = "<?php\n/*\nPlugin Name: <script>Managed fixture</script>\nVersion: 1.0\nUpdate URI: https://github.com/owner/fixture\n*/\n";
foreach ( array( 'fixture/main.php', 'other/main.php', 'shared/one.php', 'shared/two.php', 'ORPHAN/different.php', 'legacy.php' ) as $basename ) {
 $directory = dirname( WP_PLUGIN_DIR . '/' . $basename );
 if ( ! is_dir( $directory ) ) { mkdir( $directory ); }
 file_put_contents( WP_PLUGIN_DIR . '/' . $basename, $headers );
}
$registration = new TenT\GitHubUpdater\Registry\Registration( 'fixture/main.php', 'owner', 'fixture' );
$orphan = new TenT\GitHubUpdater\Registry\Registration( 'orphan/main.php', 'owner', 'orphan' );
$envelope = array( 'schema_version' => 1, 'registrations' => array( $registration->plugin_basename => $registration->to_array(), $orphan->plugin_basename => $orphan->to_array() ) );
$registry_read = static fn() => $envelope;
$deny_write = static function () { throw new RuntimeException( 'Unexpected registry write during render.' ); };
$denied_http=0;
$deny_http = static function () use ( &$denied_http ) { ++$denied_http; throw new RuntimeException( 'Unexpected HTTP during render.' ); };
add_filter( 'pre_option_wordpress_github_updater_registry', $registry_read );
add_filter( 'pre_update_option_wordpress_github_updater_registry', $deny_write );
add_filter( 'pre_http_request', $deny_http );
$hashes = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WP_PLUGIN_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) { $hashes[$file->getPathname()] = hash_file( 'sha256', $file->getPathname() ); }
try {
 wp_clean_plugins_cache( false );
 ob_start();
 try { ( new TenT\GitHubUpdater\Admin\Registry_Page() )->render(); $html = ob_get_contents(); } finally { ob_end_clean(); }
 require_once dirname( __DIR__ ) . '/support/admin-markup.php';
 check_admin_markup( $html );
 foreach ( array( 'fixture/main.php', 'orphan/main.php' ) as $basename ) {
  foreach ( array( 'Remove registration for ', 'Check now for ' ) as $label ) {
   if ( ! str_contains( $html, 'aria-label="' . $label . $basename . '"' ) ) { throw new RuntimeException( 'Missing contextual native row action.' ); }
  }
 }
 foreach ( array( 'Manage installed plugins', 'plugins.php?page=wordpress-github-updater-install', 'Not installed — registration retained', 'multiple plugin entry points', 'another registration manages this directory', 'unsupported standalone file or path', 'Remove registration', 'value="other/main.php">' ) as $expected ) {
  if ( ! str_contains( $html, $expected ) ) { throw new RuntimeException( 'Missing native management output: ' . $expected ); }
 }
 if ( str_contains( $html, '<script>' ) || ! str_contains( $html, '&lt;script&gt;Managed fixture' ) || str_contains( $html, 'not available yet' ) ) { throw new RuntimeException( 'Escaping or stale presentation failure.' ); }
 if ( ! preg_match( '/<select[^>]+id="10t-gu-plugin"[^>]*>(.*?)<\/select>/s', $html, $select ) ) { throw new RuntimeException( 'Missing registration choices.' ); }
 foreach ( array( 'shared/one.php', 'shared/two.php', 'ORPHAN/different.php', 'legacy.php' ) as $basename ) { if ( ! str_contains( $select[1], 'value="' . $basename . '" disabled' ) ) { throw new RuntimeException( 'Unsafe choice enabled.' ); } }
 foreach ( $hashes as $path => $hash ) { if ( ! is_file( $path ) || hash_file( 'sha256', $path ) !== $hash ) { throw new RuntimeException( 'Rendering changed plugin files.' ); } }
 // Metadata status reads process-local native site-transient cache only, never HTTP.
 $cache_key = '10t_gu_releases_v2_' . hash( 'sha256', 'site:' . get_current_blog_id() . ':2022-11-28:5:100:' . $registration->repository_url );
 $release = array( 'id'=>1, 'tag_name'=>'v2.0', 'draft'=>false, 'prerelease'=>false, 'published_at'=>'2026-11-28T12:00:00Z', 'assets'=>array( array( 'id'=>10, 'name'=>'fixture.zip', 'state'=>'uploaded', 'size'=>100, 'url'=>'https://api.github.com/repos/owner/fixture/releases/assets/10', 'browser_download_url'=>'https://github.com/owner/fixture/releases/download/v2.0/fixture.zip' ) ) );
 $success = array( 'schema_version'=>2, 'repository_url'=>$registration->repository_url, 'created_at'=>time(), 'expires_at'=>time()+43200, 'kind'=>'success', 'releases'=>array( $release ) );
 foreach ( array( 'newer', 'empty', 'cooldown', 'expired' ) as $state ) {
  wp_cache_delete( $cache_key, 'site-transient' ); wp_cache_delete( $cache_key . '_cooldown', 'site-transient' );
  $entry = $success;
  if ( 'empty' === $state ) { $entry['releases'] = array(); }
  if ( 'expired' === $state ) { $entry['created_at'] = time()-43200; $entry['expires_at'] = time(); }
  if ( 'cooldown' === $state ) {
   $entry = array( 'created_at'=>time(), 'until'=>time()+120, 'error'=>array( 'code'=>'github_updater_api_rate_limited', 'message'=>'REMOTE_SECRET <script>', 'data'=>array( 'retry_at'=>time()+120 ) ) );
   wp_cache_set( $cache_key . '_cooldown', $entry, 'site-transient' );
  } else { wp_cache_set( $cache_key, $entry, 'site-transient' ); }
  ob_start();
  try { ( new TenT\GitHubUpdater\Admin\Registry_Page() )->render(); $status_html = ob_get_contents(); } finally { ob_end_clean(); }
  $expected = array( 'newer'=>'Newer release in cached metadata:', 'empty'=>'No stable releases', 'cooldown'=>'Retry no earlier than:', 'expired'=>'No current cached check' )[$state];
  if ( ! str_contains( $status_html, $expected ) || str_contains( $status_html, 'REMOTE_SECRET' ) || str_contains( $status_html, '/releases/assets/10' ) || str_contains( $status_html, '/download/v2.0/' ) ) { throw new RuntimeException( 'Native cache-only status failure: ' . $state ); }
 }
 wp_cache_delete( $cache_key, 'site-transient' ); wp_cache_delete( $cache_key . '_cooldown', 'site-transient' );
 if ( 'audit' === $mode ) {
  require_once dirname( __DIR__, 2 ) . '/includes/admin/class-install-page.php';
  $registry_page = new TenT\GitHubUpdater\Admin\Registry_Page();
  $install_page = new TenT\GitHubUpdater\Admin\Install_Page();
  $token = str_repeat( 'a', 64 );
  $actions = array(
   array( $registry_page, 'register', 'plugin_basename', 'fixture/main.php', '10t_gu_register', array( 'update_plugins' ) ),
   array( $registry_page, 'remove', 'plugin_basename', 'fixture/main.php', '10t_gu_remove_fixture/main.php', array( 'update_plugins' ) ),
   array( $registry_page, 'check', 'plugin_basename', 'fixture/main.php', '10t_gu_check_fixture/main.php', array( 'update_plugins' ) ),
   array( $install_page, 'inspect', 'repository_url', 'https://github.com/owner/fixture', '10t_gu_install_preview', array( 'update_plugins', 'install_plugins' ) ),
   array( $install_page, 'install', 'review_token', $token, '10t_gu_install_confirm_' . hash( 'sha256', $token ), array( 'update_plugins', 'install_plugins' ) ),
  );
  $audit_denials = 0;
  wp_cache_set( 'update_plugins', (object) array( 'sentinel'=>true ), 'site-transient' );
  $native_cache = serialize( get_site_transient( 'update_plugins' ) );
  foreach ( $actions as [$page,$operation,$field,$value,$purpose,$caps] ) {
   $action = TenT\GitHubUpdater\Admin_Nonce::action( $purpose );
   $nonce = wp_create_nonce( $action );
   if ( ! wp_verify_nonce( $nonce, $action ) ) { throw new RuntimeException( 'Native current-action nonce failed.' ); }
   $post = array( $field=>$value, '_wpnonce'=>$nonce, 'repository_url'=>'https://github.com/owner/fixture' );
   if ( 'inspect' === $operation ) { $post[$field] = $value; }
   $expired = substr( wp_hash( ( wp_nonce_tick( $action )-2 ) . '|' . $action . '|' . get_current_user_id() . '|' . wp_get_session_token(), 'nonce' ), -12, 10 );
   if ( wp_verify_nonce( $expired, $action ) ) { throw new RuntimeException( 'Old native nonce accepted.' ); }
   $bad_requests = array( array( $post, 'GET' ) );
   foreach ( array( '', $expired, wp_create_nonce( $purpose ), wp_create_nonce( $purpose . ':site:' . ( get_current_blog_id()+1 ) ), array( 'nonce' ) ) as $wrong_nonce ) {
    $bad=$post; $bad['_wpnonce']=$wrong_nonce; $bad_requests[]=array( $bad, 'POST' );
   }
   if ( in_array( $operation, array( 'remove', 'check', 'install' ), true ) ) {
    $bad=$post; $bad[$field]='install'===$operation?str_repeat('b',64):'other/main.php'; $bad_requests[]=array( $bad, 'POST' );
   }
   foreach ( $bad_requests as [$bad,$method] ) {
    if ( ! is_wp_error( $page->process_request( $operation, $bad, $method ) ) ) { throw new RuntimeException( 'Native request was not rejected: '.$operation ); }
    ++$audit_denials;
   }
   foreach ( $caps as $denied_cap ) {
    $deny_cap = static fn( $mapped, $cap ) => $cap === $denied_cap ? array( 'do_not_allow' ) : $mapped;
    add_filter( 'map_meta_cap', $deny_cap, PHP_INT_MAX, 2 );
    try { if ( ! is_wp_error( $page->process_request( $operation, $post, 'POST' ) ) ) { throw new RuntimeException( 'Native missing capability accepted.' ); } ++$audit_denials; }
    finally { remove_filter( 'map_meta_cap', $deny_cap, PHP_INT_MAX ); }
   }
   // Native nonce verification changes with actor and parsed login-session token.
   wp_set_current_user( 0 );
   try {
    if ( wp_verify_nonce( $nonce, $action ) || ! is_wp_error( $page->process_request( $operation, $post, 'POST' ) ) ) { throw new RuntimeException( 'Anonymous actor reused native nonce.' ); }
    ++$audit_denials;
   } finally { wp_set_current_user( $admins[0]->ID ); }
   $saved_cookie=$_COOKIE[LOGGED_IN_COOKIE]??null;
   $_COOKIE[LOGGED_IN_COOKIE]=$admins[0]->user_login.'|'.(time()+3600).'|different-audit-session|unused-signature';
   try {
    if ( wp_verify_nonce( $nonce, $action ) || ! is_wp_error( $page->process_request( $operation, $post, 'POST' ) ) ) { throw new RuntimeException( 'Another parsed session reused nonce.' ); }
    ++$audit_denials;
   } finally { if(null===$saved_cookie){unset($_COOKIE[LOGGED_IN_COOKIE]);}else{$_COOKIE[LOGGED_IN_COOKIE]=$saved_cookie;} }
   if ( 0 !== $denied_http || $native_cache !== serialize( get_site_transient( 'update_plugins' ) ) ) { throw new RuntimeException( 'Rejected request touched HTTP/native cache.' ); }
  }
  wp_cache_delete( 'update_plugins', 'site-transient' );
  echo 'PASS: '.$audit_denials.' native denied action requests and real nonce scope/actor/session checks; no HTTP or native-cache mutation (not authenticated browser requests).' . "\n";
 }
 if ( 'check' === $mode ) {
  // Only process-local caches change; HTTP is mocked and no installed code is executed.
  remove_filter( 'pre_http_request', $deny_http );
  $manual_requests = array();
  $http = static function ( $pre, $args, $url ) use ( &$manual_requests, $release ) {
   $manual_requests[] = $url;
   if ( ! empty( $args['stream'] ) ) { throw new RuntimeException( 'Manual check downloaded an asset.' ); }
   if ( 'https://api.github.com/repos/owner/fixture' === $url ) { $body = array( 'full_name'=>'owner/fixture', 'private'=>false ); }
   elseif ( str_starts_with( $url, 'https://api.github.com/repos/owner/fixture/releases?' ) ) { parse_str( parse_url( $url, PHP_URL_QUERY ), $query ); $body = '1' === $query['page'] ? array( $release ) : array(); }
   else { throw new RuntimeException( 'Unexpected provider check: ' . $url ); }
   return array( 'response'=>array( 'code'=>200 ), 'headers'=>array( 'content-type'=>'application/json' ), 'body'=>json_encode( $body ) );
  };
  add_filter( 'pre_http_request', $http, 10, 3 );
  $page = new TenT\GitHubUpdater\Admin\Registry_Page();
  $_SERVER['REQUEST_METHOD'] = 'POST';
  $_POST = array( 'plugin_basename'=>'fixture/main.php', '_wpnonce'=>wp_create_nonce( TenT\GitHubUpdater\Admin_Nonce::action( '10t_gu_check_fixture/main.php' ) ), 'package'=>'https://evil.test/ignored.zip' );
  $redirect = static function ( $url, $status ) { $GLOBALS['management_redirect'] = array( $url, $status ); throw new RuntimeException( 'fixture_redirect' ); };
  add_filter( 'wp_redirect', $redirect, 10, 2 );
  try {
   foreach ( array( 'success', 'cooldown' ) as $check_mode ) {
    wp_cache_set( 'update_plugins', (object) array( 'response'=>array( 'other/main.php'=>(object) array( 'package'=>'https://example.test/old.zip' ) ) ), 'site-transient' );
    if ( 'cooldown' === $check_mode ) {
     wp_cache_delete( $cache_key, 'site-transient' );
     wp_cache_set( $cache_key . '_cooldown', array( 'created_at'=>time(), 'until'=>time()+120, 'error'=>array( 'code'=>'github_updater_api_rate_limited', 'message'=>'REMOTE_SECRET', 'data'=>array( 'retry_at'=>time()+120 ) ) ), 'site-transient' );
    }
    $before_requests = count( $manual_requests );
    try { $page->handle_check(); } catch ( RuntimeException $error ) { if ( 'fixture_redirect' !== $error->getMessage() ) { throw $error; } }
    if ( array( admin_url( 'plugins.php?page=wordpress-github-updater' ), 303 ) !== ( $GLOBALS['management_redirect'] ?? null ) || false !== get_site_transient( 'update_plugins' ) || count( $manual_requests ) !== $before_requests + ( 'success' === $check_mode ? 3 : 0 ) ) { throw new RuntimeException( 'Manual handler redirect/cache/HTTP failed: ' . $check_mode ); }
    add_filter( 'pre_http_request', $deny_http );
    ob_start();
    try { $page->render(); $checked_html = ob_get_contents(); } finally { ob_end_clean(); remove_filter( 'pre_http_request', $deny_http ); }
    if ( ! str_contains( $checked_html, 'success' === $check_mode ? 'GitHub check completed.' : 'GitHub cooldown' ) || str_contains( $checked_html, 'REMOTE_SECRET' ) ) { throw new RuntimeException( 'Unsafe or missing manual check notice.' ); }
    ob_start();
    try { $page->render(); $again = ob_get_contents(); } finally { ob_end_clean(); }
    if ( str_contains( $again, 'notice-success' ) || str_contains( $again, 'notice-error' ) ) { throw new RuntimeException( 'Manual notice replayed.' ); }
   }
  } finally { remove_filter( 'wp_redirect', $redirect, 10 ); remove_filter( 'pre_http_request', $http, 10 ); add_filter( 'pre_http_request', $deny_http ); }
  wp_cache_delete( $cache_key, 'site-transient' ); wp_cache_delete( $cache_key . '_cooldown', 'site-transient' );
 }
 // A second fixture snapshot has only an unsupported standalone plugin.
 foreach ( $hashes as $path => $hash ) { if ( WP_PLUGIN_DIR . '/legacy.php' !== $path ) { unlink( $path ); } }
 wp_clean_plugins_cache( false );
 ob_start();
 try { ( new TenT\GitHubUpdater\Admin\Registry_Page() )->render(); $empty_html = ob_get_contents(); } finally { ob_end_clean(); }
 if ( ! str_contains( $empty_html, 'No eligible installed plugins' ) || ! preg_match( '/<input[^>]+value="Register plugin"[^>]+disabled="disabled"/', $empty_html ) || ! preg_match( '/<select[^>]+id="10t-gu-plugin"[^>]+ disabled/', $empty_html ) ) { throw new RuntimeException( 'Native empty-state controls not disabled.' ); }
 if ( ! str_contains( $empty_html, 'Remove registration' ) || hash_file( 'sha256', WP_PLUGIN_DIR . '/legacy.php' ) !== $hashes[WP_PLUGIN_DIR . '/legacy.php'] ) { throw new RuntimeException( 'Empty state blocked removal or changed files.' ); }
 echo "PASS: native registry management rendering, installed/orphan distinction, scoped native links, conflict reasons, escaped headers, no registry/source writes, renderer HTTP denied; optional check mode verifies forced metadata/nonce/redirect/cooldown/core-cache invalidation (isolated tree, process-local registry/actor).\n";
} finally {
 remove_filter( 'pre_option_wordpress_github_updater_registry', $registry_read );
 remove_filter( 'pre_update_option_wordpress_github_updater_registry', $deny_write );
 remove_filter( 'pre_http_request', $deny_http );
 if ( $before !== array( get_option( 'wordpress_github_updater_registry' ), get_option( 'active_plugins' ), get_option( 'auto_update_plugins' ) ) ) { throw new RuntimeException( 'Actual registry/activation/automatic choices changed.' ); }
 erase_management_fixture( $fixture );
}
