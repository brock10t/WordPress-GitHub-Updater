<?php
/** Container-only native minimum/runtime compatibility checks. */
if ( '1' !== getenv( 'TEN_T_RUNTIME_MATRIX' ) ) { fwrite( STDERR, "Container-only fixture.\n" ); exit( 2 ); }
$core = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
$phase = $argv[2] ?? '';
if ( ! $core || ! str_starts_with( $core, '/workspace/cores/' ) || ! in_array( $phase, array( 'install', 'verify', 'forced-unsupported' ), true ) ) { throw new RuntimeException( 'Invalid private matrix invocation.' ); }
function matrix_native_assert( bool $ok, string $message ): void { if ( ! $ok ) { throw new RuntimeException( $message ); } }
function matrix_pre( string $hook, callable $callback, int $arguments = 0 ): void { $GLOBALS['wp_filter'][$hook][10][] = array( 'function'=>$callback, 'accepted_args'=>$arguments ); }
$_SERVER['HTTP_HOST'] = 'matrix.invalid'; $_SERVER['SERVER_NAME'] = 'matrix.invalid';
$_SERVER['REQUEST_URI'] = '/wp-admin/install.php'; $_SERVER['PHP_SELF'] = '/wp-admin/install.php';
$_SERVER['SCRIPT_NAME'] = '/wp-admin/install.php'; $_SERVER['SCRIPT_FILENAME'] = $core . '/wp-admin/install.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
define( 'WP_ADMIN', true ); define( 'WP_DISABLE_FATAL_ERROR_HANDLER', true );
if ( 'install' === $phase ) { define( 'WP_INSTALLING', true ); }
// Core6.5/6.6 can emit engine deprecations on newer PHP; plugin-only tests use E_ALL separately.
error_reporting( E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED );
matrix_pre( 'pre_wp_mail', static fn() => true );
matrix_pre( 'pre_http_request', static function ( $pre, $args, $url ) {
 if ( isset( $GLOBALS['matrix_http'] ) ) { return ( $GLOBALS['matrix_http'] )( $url, $args ); }
 return new WP_Error( 'matrix_offline', 'No external HTTP in the private matrix.' );
}, 3 );
require $core . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$basename = 'wordpress-github-updater/wordpress-github-updater.php';
$supported = version_compare( PHP_VERSION, '8.2', '>=' ) && version_compare( $GLOBALS['wp_version'], '6.6', '>=' );
if ( 'install' === $phase ) {
 require_once ABSPATH . 'wp-admin/includes/upgrade.php';
 $result = wp_install( 'Private runtime matrix', 'matrix_admin', 'matrix@example.invalid', false, '', 'matrix-fixture-only-password' );
 matrix_native_assert( ! is_wp_error( $result ), 'Private WordPress installation failed.' );
 wp_installing( false ); wp_set_current_user( $result['user_id'] );
 $headers = get_plugins()[$basename] ?? null;
 matrix_native_assert( is_array( $headers ) && '8.2' === $headers['RequiresPHP'] && '6.6' === $headers['RequiresWP'], 'Native requirement header discovery failed.' );
 $activated = activate_plugin( $basename );
 if ( $supported ) {
  matrix_native_assert( ! is_wp_error( $activated ) && is_plugin_active( $basename ), 'Supported native activation failed.' );
 } else {
  $expected = version_compare( $GLOBALS['wp_version'], '6.6', '<' )
  ? ( version_compare( PHP_VERSION, '8.2', '<' ) ? 'plugin_wp_php_incompatible' : 'plugin_wp_incompatible' )
  : 'plugin_php_incompatible';
  matrix_native_assert( is_wp_error( $activated ) && $activated->get_error_code() === $expected && ! is_plugin_active( $basename ), 'Native unsupported activation did not reject cleanly.' );
  // Force only the private active option to exercise bootstrap after an environment downgrade.
  update_option( 'active_plugins', array( $basename ) );
 }
 echo 'PASS: installed private WordPress and native activation ' . ( $supported ? 'accepted' : 'rejected' ) . "; PHP " . PHP_VERSION . ' / WordPress ' . $GLOBALS['wp_version'] . ".\n";
} elseif ( ! $supported ) {
 matrix_native_assert( 'forced-unsupported' === $phase && ! class_exists( 'TenT\\GitHubUpdater\\Plugin', false ) && ! has_filter( 'update_plugins_github.com' ) && ! has_filter( 'upgrader_pre_download' ), 'Unsupported bootstrap loaded modern runtime hooks.' );
 wp_set_current_user( 1 );
 ob_start(); do_action( 'admin_notices' ); $notice = ob_get_clean();
 $expected = version_compare( PHP_VERSION, '8.2', '<' ) ? 'requires PHP 8.2' : 'requires WordPress 6.6';
 matrix_native_assert( str_contains( $notice, $expected ), 'Unsupported native bootstrap did not explain requirements.' );
 echo 'PASS: forced-active unsupported native bootstrap remains safe and renders requirements; PHP ' . PHP_VERSION . ' / WordPress ' . $GLOBALS['wp_version'] . ".\n";
} else {
 matrix_native_assert( class_exists( 'TenT\\GitHubUpdater\\Plugin', false ) && has_filter( 'update_plugins_github.com' ) && has_filter( 'upgrader_pre_download' ) && has_action( 'admin_menu' ), 'Supported fresh bootstrap hooks missing.' );
 wp_set_current_user( 1 );
 $fixture = 'matrix-managed/main.php'; $repository = 'https://github.com/owner/runtime-fixture';
 mkdir( WP_PLUGIN_DIR . '/matrix-managed' );
 file_put_contents( WP_PLUGIN_DIR . '/' . $fixture, "<?php\n/*\nPlugin Name: Matrix managed fixture\nVersion: 1.0\nUpdate URI: $repository\n*/\n" );
 wp_clean_plugins_cache( false );
 $registry = new TenT\GitHubUpdater\Registry\Registry();
 $registered = $registry->register( $fixture, $repository, false );
 matrix_native_assert( ! is_wp_error( $registered ) && $registered->plugin_basename === $fixture && ! is_plugin_active( $fixture ), 'Native registry mutation failed or activated fixture.' );
 $stored = get_option( 'wordpress_github_updater_registry' );
 matrix_native_assert( 1 === $stored['schema_version'] && isset( $stored['registrations'][$fixture] ), 'Native schema option readback failed.' );
 $GLOBALS['matrix_http'] = static function ( $url, $args ) {
  $api = 'https://api.github.com/repos/owner/runtime-fixture'; $self = 'https://api.github.com/repos/brock10t/wordpress-github-updater';
  if ( $url === $api ) { $data = array( 'full_name'=>'owner/runtime-fixture', 'private'=>false ); }
  elseif ( $url === $self ) { $data = array( 'full_name'=>'brock10t/WordPress-GitHub-Updater', 'private'=>false ); }
  elseif ( $url === $api . '/releases?per_page=100&page=1' ) { $data = array( array( 'id'=>1, 'tag_name'=>'v1.1', 'draft'=>false, 'prerelease'=>false, 'published_at'=>'2026-11-29T12:00:00Z', 'assets'=>array( array( 'id'=>10, 'name'=>'matrix-managed.zip', 'state'=>'uploaded', 'size'=>123, 'url'=>$api.'/releases/assets/10', 'browser_download_url'=>'https://github.com/owner/runtime-fixture/releases/download/v1.1/matrix-managed.zip' ) ) ) ); }
  elseif ( in_array( $url, array( $api.'/releases?per_page=100&page=2', $self.'/releases?per_page=100&page=1', $self.'/releases?per_page=100&page=2' ), true ) ) { $data = array(); }
  elseif ( 'api.wordpress.org' === parse_url( $url, PHP_URL_HOST ) && in_array( parse_url( $url, PHP_URL_PATH ), array( '/plugins/update-check/1.1/', '/themes/update-check/1.1/', '/core/version-check/1.7/' ), true ) ) { $data = array( 'plugins'=>array(), 'no_update'=>array(), 'translations'=>array(), 'offers'=>array(), 'themes'=>array() ); }
  else { throw new RuntimeException( 'Unexpected native version-smoke HTTP endpoint.' ); }
  return array( 'response'=>array( 'code'=>200 ), 'headers'=>array( 'content-type'=>'application/json' ), 'body'=>wp_json_encode( $data ) );
 };
 require_once ABSPATH . 'wp-admin/includes/update.php';
 wp_update_plugins( array( 'matrix'=>true ) ); $updates = get_site_transient( 'update_plugins' );
 matrix_native_assert( ( $updates->response[$fixture]->new_version ?? null ) === '1.1' && $updates->response[$fixture]->package === 'https://api.github.com/repos/owner/runtime-fixture/releases/assets/10', 'Native registered update offer composition failed.' );
 foreach ( array( 'packages/class-archive-manifest.php', 'packages/class-zip-inspector.php', 'packages/class-zip-contents.php', 'packages/class-plugin-headers.php', 'packages/class-packaged-plugin.php' ) as $file ) { require_once WP_PLUGIN_DIR . '/wordpress-github-updater/includes/' . $file; }
 $headers = ( new TenT\GitHubUpdater\Packages\Packaged_Plugin() )->check( '/workspace/wordpress-github-updater.zip', TenT\GitHubUpdater\Registry\Self_Registration::get(), 'v' . get_plugins()['wordpress-github-updater/wordpress-github-updater.php']['Version'] );
 matrix_native_assert( ! is_wp_error( $headers ), 'Native complete self package/runtime gate failed.' );
 $hash = hash_file( 'sha256', WP_PLUGIN_DIR . '/' . $fixture );
 matrix_native_assert( true === $registry->remove( $fixture ) && $hash === hash_file( 'sha256', WP_PLUGIN_DIR . '/' . $fixture ) && is_plugin_active( $basename ), 'Native deregistration changed installed files/updater activation.' );
 echo 'PASS: fresh hooks, real SQL registration/removal, native metadata offer and complete package gate; PHP ' . PHP_VERSION . ' / WordPress ' . $GLOBALS['wp_version'] . ".\n";
}
echo 'PASS: matrix phase ' . $phase . " complete\n";
