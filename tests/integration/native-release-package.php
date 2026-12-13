<?php
/**
 * Opt-in release validation, native extraction and fresh packaged bootstrap.
 * Usage: php tests/integration/native-release-package.php /absolute/wp /absolute/wordpress-github-updater.zip v0.1.0
 * Reads original DB state only; all package extraction occurs in a private temp tree.
 */
$root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
if ( false === $root || ! is_file( $root . '/wp-load.php' ) || ! isset( $argv[2], $argv[3] ) ) {
 fwrite( STDERR, "Usage: php tests/integration/native-release-package.php /absolute/wp /absolute/wordpress-github-updater.zip v0.1.0\n" ); exit( 2 );
}
$boot = '--boot' === $argv[2];
define( 'DISABLE_WP_CRON', true );
$GLOBALS['wp_filter']['pre_http_request'][PHP_INT_MAX][] = array( 'function'=>static function () { throw new RuntimeException( 'Release verification attempted HTTP.' ); }, 'accepted_args'=>0 );
if ( $boot ) {
 define( 'WP_ADMIN', true );
 define( 'WP_CONTENT_DIR', $argv[3] . '/content' );
 define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
 $GLOBALS['wp_filter']['pre_option_active_plugins'][10][] = array( 'function'=>static fn() => array( 'wordpress-github-updater/wordpress-github-updater.php' ), 'accepted_args'=>0 );
}
require $root . '/wp-load.php';
if ( is_multisite() ) { throw new RuntimeException( 'Use a standard single-site root; packaged Multisite bootstrap remains separate.' ); }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
if ( $boot ) {
 $class = 'TenT\\GitHubUpdater\\Plugin';
 $headers = get_plugins()['wordpress-github-updater/wordpress-github-updater.php'] ?? null;
 if ( ! class_exists( $class, false ) || ! is_array( $headers ) || ! str_starts_with( ( new ReflectionClass( $class ) )->getFileName(), WP_PLUGIN_DIR . '/' ) || ! has_filter( 'update_plugins_github.com' ) || ! has_filter( 'upgrader_pre_download' ) || ! has_action( 'admin_menu' ) ) {
  throw new RuntimeException( 'Packaged plugin did not bootstrap its own runtime and admin/update/guard hooks.' );
 }
 echo "PASS: fresh native bootstrap loads packaged runtime and admin/update/guard hooks without HTTP.\n";
 exit;
}
$zip = realpath( $argv[2] );
if ( false === $zip || basename( $zip ) !== 'wordpress-github-updater.zip' || is_link( $argv[2] ) ) { throw new RuntimeException( 'Expected a regular uploaded asset named wordpress-github-updater.zip.' ); }
foreach ( array(
 'registry/class-self-registration.php', 'registry/class-update-uri.php',
 'github/class-repository.php', 'github/class-release-tag.php', 'github/class-version-comparison.php',
 'packages/class-archive-manifest.php', 'packages/class-zip-inspector.php', 'packages/class-zip-contents.php',
 'packages/class-plugin-headers.php', 'packages/class-packaged-plugin.php', 'packages/class-staged-files.php',
) as $file ) { require_once dirname( __DIR__, 2 ) . '/includes/' . $file; }
$identity = TenT\GitHubUpdater\Registry\Self_Registration::get();
global $wpdb;
$snapshot = static fn() => serialize( array( $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN (%s,%s,%s) ORDER BY option_name", 'wordpress_github_updater_registry', 'active_plugins', 'auto_update_plugins' ), ARRAY_A ), hash_file( 'sha256', dirname( __DIR__, 2 ) . '/wordpress-github-updater.php' ) ) );
$before = $snapshot();
$fixture = sys_get_temp_dir() . '/10t-release-' . bin2hex( random_bytes( 6 ) );
mkdir( $fixture, 0700 );
$erase = static function ( string $path ) use ( &$erase ): void {
 if ( is_link( $path ) || ! is_dir( $path ) ) { unlink( $path ); return; }
 foreach ( scandir( $path ) as $entry ) { if ( '.' !== $entry && '..' !== $entry ) { $erase( $path . '/' . $entry ); } }
 rmdir( $path );
};
try {
 $protected = $fixture . '/protected.zip';
 if ( ! copy( $zip, $protected ) || ! chmod( $protected, 0600 ) ) { throw new RuntimeException( 'Cannot protect package bytes.' ); }
 $checked = ( new TenT\GitHubUpdater\Packages\Packaged_Plugin() )->check( $protected, $identity, $argv[3] );
 if ( $checked instanceof WP_Error ) { throw new RuntimeException( 'Packaged release gate failed: ' . $checked->get_error_code() ); }
 $contents = new TenT\GitHubUpdater\Packages\Zip_Contents();
 $fingerprints = $contents->fingerprints( $protected, $identity );
 if ( $fingerprints instanceof WP_Error ) { throw new RuntimeException( 'Package fingerprints failed.' ); }
 $expected = array( 'wordpress-github-updater.php', 'README.md', 'USER-GUIDE.md', 'PUBLISHING.md', 'ARCHITECTURE.md', 'DEVELOPMENT.md', 'DESIGN.md' );
 foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
  if ( $file->isFile() && 'php' === $file->getExtension() ) { $expected[] = substr( $file->getPathname(), strlen( dirname( __DIR__, 2 ) ) + 1 ); }
 }
 foreach ( array( 'LICENSE', 'LICENSE.md', 'LICENSE.txt' ) as $license ) { if ( is_file( dirname( __DIR__, 2 ) . '/' . $license ) ) { $expected[] = $license; } }
 if ( count( $expected ) !== count( $fingerprints ) ) { throw new RuntimeException( 'Release inventory has missing or extra entries.' ); }
 foreach ( $expected as $name ) {
  $entry = $fingerprints[ $identity->plugin_slug . '/' . $name ] ?? null;
  if ( ! is_array( $entry ) || $entry['sha256'] !== hash_file( 'sha256', dirname( __DIR__, 2 ) . '/' . $name ) ) { throw new RuntimeException( 'Release does not match complete checkout runtime/documentation inventory.' ); }
 }
 mkdir( $fixture . '/content' ); mkdir( $fixture . '/content/plugins' );
 require_once ABSPATH . 'wp-admin/includes/file.php';
 require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
 require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
 $direct = static fn() => 'direct';
 add_filter( 'filesystem_method', $direct );
 try { $connected = WP_Filesystem( array(), $fixture . '/content/plugins', true ); } finally { remove_filter( 'filesystem_method', $direct ); }
 if ( ! $connected || ! $wp_filesystem instanceof WP_Filesystem_Direct ) { throw new RuntimeException( 'Private direct filesystem initialization failed.' ); }
 $unpacked = unzip_file( $protected, $fixture . '/content/plugins' );
 if ( $unpacked instanceof WP_Error || true !== $unpacked ) { throw new RuntimeException( 'Native extraction failed.' ); }
 $matched = ( new TenT\GitHubUpdater\Packages\Staged_Files() )->check( $protected, $fixture . '/content/plugins', $identity );
 if ( $matched instanceof WP_Error ) { throw new RuntimeException( 'Extracted release differs from validated ZIP bytes.' ); }
 $process = proc_open( array( PHP_BINARY, __FILE__, $root, '--boot', $fixture ), array( 1=>array( 'pipe', 'w' ), 2=>array( 'pipe', 'w' ) ), $pipes );
 if ( ! is_resource( $process ) ) { throw new RuntimeException( 'Cannot start packaged bootstrap worker.' ); }
 $stdout = stream_get_contents( $pipes[1] ); $stderr = stream_get_contents( $pipes[2] ); fclose( $pipes[1] ); fclose( $pipes[2] );
 $status = proc_close( $process );
 if ( 0 !== $status || '' !== $stderr || ! str_contains( $stdout, 'PASS: fresh native bootstrap' ) ) { throw new RuntimeException( 'Fresh packaged bootstrap failed: ' . $stderr ); }
 echo $stdout;
 if ( $before !== $snapshot() ) { throw new RuntimeException( 'Release verification changed original source/options.' ); }
 echo 'PASS: complete release inventory/SHA256, ZIP/CRC/identity/tag/runtime gates, native extraction/staged-byte matching and original source/options preservation; ' . count( $fingerprints ) . " files.\n";
} finally { $erase( $fixture ); }
