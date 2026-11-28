<?php
/**
 * Opt-in read-only native management rendering on an isolated single-site tree.
 * Usage: php tests/integration/native-registry-management.php /absolute/disposable/wp
 * Uses real DB reads for existing state snapshots; no registry/user/plugin writes.
 *
 * @package TenTGitHubUpdater
 */
$wordpress_root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
if ( false === $wordpress_root || ! is_file( $wordpress_root . '/wp-load.php' ) || ! is_file( $wordpress_root . '/wp-config.php' ) ) {
 fwrite( STDERR, "Usage: php tests/integration/native-registry-management.php /absolute/disposable/wp\n" );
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
$deny_http = static function () { throw new RuntimeException( 'Unexpected HTTP during render.' ); };
add_filter( 'pre_option_wordpress_github_updater_registry', $registry_read );
add_filter( 'pre_update_option_wordpress_github_updater_registry', $deny_write );
add_filter( 'pre_http_request', $deny_http );
$hashes = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WP_PLUGIN_DIR, FilesystemIterator::SKIP_DOTS ) ) as $file ) { $hashes[$file->getPathname()] = hash_file( 'sha256', $file->getPathname() ); }
try {
 wp_clean_plugins_cache( false );
 ob_start();
 try { ( new TenT\GitHubUpdater\Admin\Registry_Page() )->render(); $html = ob_get_contents(); } finally { ob_end_clean(); }
 foreach ( array( 'Manage installed plugins', 'plugins.php?page=wordpress-github-updater-install', 'Not installed — registration retained', 'multiple plugin entry points', 'another registration manages this directory', 'unsupported standalone file or path', 'Remove registration', 'value="other/main.php">' ) as $expected ) {
  if ( ! str_contains( $html, $expected ) ) { throw new RuntimeException( 'Missing native management output: ' . $expected ); }
 }
 if ( str_contains( $html, '<script>' ) || ! str_contains( $html, '&lt;script&gt;Managed fixture' ) || str_contains( $html, 'not available yet' ) ) { throw new RuntimeException( 'Escaping or stale presentation failure.' ); }
 if ( ! preg_match( '/<select[^>]+id="10t-gu-plugin"[^>]*>(.*?)<\/select>/s', $html, $select ) ) { throw new RuntimeException( 'Missing registration choices.' ); }
 foreach ( array( 'shared/one.php', 'shared/two.php', 'ORPHAN/different.php', 'legacy.php' ) as $basename ) { if ( ! str_contains( $select[1], 'value="' . $basename . '" disabled' ) ) { throw new RuntimeException( 'Unsafe choice enabled.' ); } }
 foreach ( $hashes as $path => $hash ) { if ( ! is_file( $path ) || hash_file( 'sha256', $path ) !== $hash ) { throw new RuntimeException( 'Rendering changed plugin files.' ); } }
 // A second fixture snapshot has only an unsupported standalone plugin.
 foreach ( $hashes as $path => $hash ) { if ( WP_PLUGIN_DIR . '/legacy.php' !== $path ) { unlink( $path ); } }
 wp_clean_plugins_cache( false );
 ob_start();
 try { ( new TenT\GitHubUpdater\Admin\Registry_Page() )->render(); $empty_html = ob_get_contents(); } finally { ob_end_clean(); }
 if ( ! str_contains( $empty_html, 'No eligible installed plugins' ) || ! preg_match( '/<input[^>]+value="Register plugin"[^>]+disabled="disabled"/', $empty_html ) || ! preg_match( '/<select[^>]+id="10t-gu-plugin"[^>]+ disabled/', $empty_html ) ) { throw new RuntimeException( 'Native empty-state controls not disabled.' ); }
 if ( ! str_contains( $empty_html, 'Remove registration' ) || hash_file( 'sha256', WP_PLUGIN_DIR . '/legacy.php' ) !== $hashes[WP_PLUGIN_DIR . '/legacy.php'] ) { throw new RuntimeException( 'Empty state blocked removal or changed files.' ); }
 echo "PASS: native registry management rendering, installed/orphan distinction, scoped native links, conflict reasons, escaped headers, no HTTP/registry/source writes (isolated tree, process-local registry/actor).\n";
} finally {
 remove_filter( 'pre_option_wordpress_github_updater_registry', $registry_read );
 remove_filter( 'pre_update_option_wordpress_github_updater_registry', $deny_write );
 remove_filter( 'pre_http_request', $deny_http );
 if ( $before !== array( get_option( 'wordpress_github_updater_registry' ), get_option( 'active_plugins' ), get_option( 'auto_update_plugins' ) ) ) { throw new RuntimeException( 'Actual registry/activation/automatic choices changed.' ); }
 erase_management_fixture( $fixture );
}
