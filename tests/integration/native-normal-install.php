<?php
/** Container-only native ZIP installation and ordinary single-site lifecycle. */
if ( '1' !== getenv( 'TEN_T_RUNTIME_MATRIX' ) ) { exit( 2 ); }
$core = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
$phase = $argv[2] ?? '';
if ( ! $core || ! str_starts_with( $core, '/workspace/cores/' ) || ! in_array( $phase, array( 'setup', 'install', 'fresh', 'inactive' ), true ) ) { throw new RuntimeException( 'Invalid private installation invocation.' ); }
function normal_assert( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }
$_SERVER['HTTP_HOST'] = 'matrix.invalid';
$_SERVER['SERVER_NAME'] = 'matrix.invalid';
$_SERVER['REQUEST_URI'] = '/wp-admin/plugins.php';
$_SERVER['PHP_SELF'] = '/wp-admin/plugins.php';
$_SERVER['SCRIPT_NAME'] = '/wp-admin/plugins.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
define( 'WP_ADMIN', true );
if ( 'setup' === $phase ) { define( 'WP_INSTALLING', true ); }
define( 'WP_DISABLE_FATAL_ERROR_HANDLER', true );
$GLOBALS['wp_filter']['pre_wp_mail'][10][] = array( 'function' => static fn() => true, 'accepted_args' => 0 );
$GLOBALS['wp_filter']['pre_http_request'][10][] = array( 'function' => static fn() => new WP_Error( 'normal_offline', 'External HTTP disabled.' ), 'accepted_args' => 0 );
require $core . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
if ( 'setup' === $phase ) {
 require_once ABSPATH . 'wp-admin/includes/upgrade.php';
 $result = wp_install( 'Private installation audit', 'matrix_admin', 'matrix@example.invalid', false, '', 'matrix-fixture-only-password' );
 normal_assert( ! is_wp_error( $result ), 'Private WordPress installation failed.' );
 echo "PASS: normal installation phase setup\n";
 exit( 0 );
}
wp_set_current_user( 1 );
normal_assert( ! is_multisite() && current_user_can( 'install_plugins' ), 'Private single-site administrator required.' );
$basename = 'wordpress-github-updater/wordpress-github-updater.php';
$root = WP_PLUGIN_DIR . '/wordpress-github-updater';
$state = '/workspace/' . basename( $core ) . '-' . str_replace( '.', '', PHP_VERSION ) . '-normal-state.json';
function normal_inventory( $root ) {
 $files = array();
 foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
  normal_assert( ! $file->isLink() && $file->isFile(), 'Unexpected installed tree entry.' );
  $files[substr( $file->getPathname(), strlen( $root ) + 1 )] = hash_file( 'sha256', $file->getPathname() );
 }
 ksort( $files ); return $files;
}
if ( 'install' === $phase ) {
 // Remove only the known inactive source copy supplied to the private container.
 normal_assert( ! is_plugin_active( $basename ) && ! class_exists( 'TenT\\GitHubUpdater\\Plugin', false ), 'Fresh installation fixture unexpectedly loaded the updater.' );
 deactivate_plugins( $basename );
 WP_Filesystem();
 normal_assert( $GLOBALS['wp_filesystem'] instanceof WP_Filesystem_Direct && $GLOBALS['wp_filesystem']->delete( $root, true ) && ! file_exists( $root ), 'Private source copy removal failed.' );
 wp_clean_plugins_cache( false );
 $registry = get_option( 'wordpress_github_updater_registry' );
 $auto = get_option( 'auto_update_plugins' );
 $skin = new WP_Ajax_Upgrader_Skin();
 $upgrader = new Plugin_Upgrader( $skin );
 $result = $upgrader->install( '/workspace/wordpress-github-updater.zip' );
 normal_assert( true === $result && ! $skin->get_errors()->has_errors(), 'Native local ZIP installation failed.' );
 normal_assert( ! is_plugin_active( $basename ) && ! is_plugin_active_for_network( $basename ), 'ZIP installation activated the plugin.' );
 $expected = array(); $zip = new ZipArchive();
 normal_assert( true === $zip->open( '/workspace/wordpress-github-updater.zip' ), 'Cannot inspect trusted built ZIP.' );
 for ( $i = 0; $i < $zip->numFiles; ++$i ) {
  $name = $zip->getNameIndex( $i );
  normal_assert( str_starts_with( $name, 'wordpress-github-updater/' ), 'Unexpected release root.' );
  if ( ! str_ends_with( $name, '/' ) ) { $expected[substr( $name, 25 )] = hash( 'sha256', $zip->getFromIndex( $i ) ); }
 }
 $zip->close(); ksort( $expected );
 normal_assert( $expected === normal_inventory( $root ), 'Installed files differ from release ZIP.' );
 $headers = get_plugins()[$basename] ?? array();
 normal_assert( '10T GitHub Updater' === ( $headers['Name'] ?? '' ) && '6.6' === $headers['RequiresWP'] && '8.2' === $headers['RequiresPHP'], 'Native installed discovery/header mismatch.' );
 normal_assert( $registry === get_option( 'wordpress_github_updater_registry' ) && $auto === get_option( 'auto_update_plugins' ), 'Installation changed registry or auto choices.' );
 normal_assert( ! is_wp_error( activate_plugin( $basename ) ) && is_plugin_active( $basename ), 'Installed ZIP activation failed.' );
 file_put_contents( $state, json_encode( array( 'files' => $expected, 'registry' => $registry, 'auto' => $auto ) ) );
} else {
 $saved = json_decode( file_get_contents( $state ), true );
 normal_assert( $saved['files'] === normal_inventory( $root ) && $saved['registry'] === get_option( 'wordpress_github_updater_registry' ) && $saved['auto'] === get_option( 'auto_update_plugins' ), 'Fresh process changed files or preferences.' );
 if ( 'fresh' === $phase ) {
  normal_assert( is_plugin_active( $basename ) && class_exists( 'TenT\\GitHubUpdater\\Plugin', false ) && has_filter( 'update_plugins_github.com' ) && has_filter( 'upgrader_pre_download' ) && has_action( 'admin_menu' ), 'Installed ZIP fresh bootstrap missing hooks.' );
  normal_assert( false === get_option( 'wordpress_github_updater_registry' ), 'Activation unexpectedly persisted a self registry.' );
  deactivate_plugins( $basename );
  normal_assert( ! is_plugin_active( $basename ), 'Native deactivation failed.' );
 } else {
  normal_assert( ! is_plugin_active( $basename ) && ! class_exists( 'TenT\\GitHubUpdater\\Plugin', false ) && ! has_filter( 'update_plugins_github.com' ) && ! has_filter( 'upgrader_pre_download' ) && ! has_action( 'admin_menu', array( 'TenT\\GitHubUpdater\\Plugin', 'register_hooks' ) ), 'Deactivated fresh bootstrap still loads updater.' );
  unlink( $state );
 }
}
normal_assert( ! file_exists( ABSPATH . '.maintenance' ), 'Maintenance file leaked.' );
echo 'PASS: normal installation phase ' . $phase . '; PHP ' . PHP_VERSION . ' / WordPress ' . $GLOBALS['wp_version'] . "\n";
