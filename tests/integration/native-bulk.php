<?php
/**
 * Opt-in native mixed-source bulk integration on a disposable single-site fixture.
 *
 * Usage: php tests/integration/native-bulk.php /absolute/wordpress/root all
 * Uses that installation's database connection for real advisory locks/read-only
 * preference snapshots. Standard wp-config.php required. Never run on production.
 * Plugin/content/maintenance files are confined to a temporary shadow core;
 * HTTP, option preferences and cache contents are process-local test fixtures.
 *
 * @package TenTGitHubUpdater
 */
$wordpress_root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
$modes = array( 'managed-first', 'unrelated-first', 'managed-download-failure', 'managed-invalid-zip', 'managed-install-failure', 'unrelated-download-failure', 'unrelated-install-failure', 'sandwich', 'unregistered-github', 'unrelated-only' );
$scenario = $argv[2] ?? '';
if ( false === $wordpress_root || ! is_file( $wordpress_root . '/wp-config.php' ) || ! is_file( $wordpress_root . '/wp-load.php' ) || ! in_array( $scenario, array_merge( $modes, array( 'all' ) ), true ) ) {
	fwrite( STDERR, "Usage: php tests/integration/native-bulk.php /absolute/wordpress/root all|scenario\n" );
	exit( 2 );
}
if ( 'all' === $scenario ) {
	foreach ( $modes as $mode ) {
		passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $wordpress_root ) . ' ' . escapeshellarg( $mode ), $status );
		if ( 0 !== $status ) {
			exit( $status );
		}
	}
	exit( 0 );
}
$fixture=sys_get_temp_dir().'/10t-native-route-'.bin2hex(random_bytes(6));mkdir($fixture);register_shutdown_function(function()use($fixture){erase_route_fixture($fixture);});mkdir($fixture.'/content');mkdir($fixture.'/content/plugins');mkdir($fixture.'/content/plugins/fixture');mkdir($fixture.'/temp');
mkdir($fixture.'/core');symlink($wordpress_root.'/wp-admin',$fixture.'/core/wp-admin');symlink($wordpress_root.'/wp-includes',$fixture.'/core/wp-includes');symlink($wordpress_root.'/index.php',$fixture.'/core/index.php');symlink($wordpress_root.'/wp-settings.php',$fixture.'/core/wp-settings.php');file_put_contents($fixture.'/core/wp-config.php',"<?php require " . var_export($wordpress_root.'/wp-config.php',true) . ";");define('ABSPATH',$fixture.'/core/');
define('WP_DISABLE_FATAL_ERROR_HANDLER',true);define('WP_CONTENT_DIR',$fixture.'/content');define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');define('WP_TEMP_DIR',$fixture.'/temp');define('FS_METHOD','direct');define('DISABLE_WP_CRON',true);

$old = array();
$new = array();
foreach ( array( 'fixture', 'other', 'second' ) as $slug ) {
	if ( ! is_dir( WP_PLUGIN_DIR . '/' . $slug ) ) {
		mkdir( WP_PLUGIN_DIR . '/' . $slug );
	}
	$uri = 'other' === $slug ? ( 'unregistered-github' === $scenario ? 'https://github.com/thirdparty/other' : '' ) : 'https://github.com/owner/' . $slug . '-repository';
	$old[ $slug ] = "<?php\n/*\nPlugin Name: Bulk $slug\nVersion: 1.0\nUpdate URI: $uri\n*/\n";
	$new[ $slug ] = str_replace( 'Version: 1.0', 'Version: 1.2', $old[ $slug ] );
	file_put_contents( WP_PLUGIN_DIR . '/' . $slug . '/main.php', $old[ $slug ] );
}
// Guard canonical storage before bootstrap or any later fixture read override.
foreach(array('cron','auto_plugin_theme_update_emails')as$option){$GLOBALS['wp_filter']['pre_update_option_'.$option][PHP_INT_MAX][]=array('function'=>static fn($new,$old)=>$old,'accepted_args'=>2);}
foreach(array('active_plugins','auto_update_plugins','wordpress_github_updater_registry')as$option){$GLOBALS['wp_filter']['pre_update_option_'.$option][PHP_INT_MAX][]=array('function'=>static function($new,$old){if($new!==$old){throw new RuntimeException('Unexpected preference mutation during update.');}return $old;},'accepted_args'=>2);}
require $wordpress_root . '/wp-load.php';
if ( is_multisite() ) {
	throw new RuntimeException( 'Single-site fixture required; Multisite coverage is separate.' );
}
wp_installing( false );
wp_using_ext_object_cache( true );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/update.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
WP_Filesystem();
$root = dirname( __DIR__, 2 ) . '/';
foreach ( array(
	'github/class-repository.php',
	'registry/class-registration.php',
	'registry/class-option-storage.php',
	'registry/class-installed-plugins.php',
	'registry/class-update-uri.php',
	'registry/class-registry-lock.php',
	'registry/class-registry.php',
	'github/class-api-client.php',
	'github/class-stable-releases.php',
	'github/class-cached-releases.php',
	'github/class-release-tag.php',
	'github/class-version-comparison.php',
	'github/class-release-asset.php',
	'github/class-release-candidate.php',
	'github/class-release-selector.php',
	'github/class-check-state.php',
	'github/class-release-check.php',
	'packages/class-archive-manifest.php',
	'packages/class-zip-inspector.php',
	'packages/class-zip-contents.php',
	'packages/class-plugin-headers.php',
	'packages/class-packaged-plugin.php',
	'packages/class-staged-files.php',
	'packages/class-replacement-check.php',
	'packages/class-asset-downloader.php',
	'updates/class-upgrade-lock.php',
	'updates/class-validated-handoff.php',
	'updates/class-native-session.php',
	'updates/class-upgrade-guard.php',
	'updates/class-request-handoff.php',
	'updates/class-native-router.php',
	'updates/class-update-metadata.php',
) as $file ) {
	require_once $root . 'includes/' . $file;
}

$actual = array( get_option( 'active_plugins' ), get_option( 'auto_update_plugins' ), get_option( 'wordpress_github_updater_registry' ), get_option( 'cron' ), get_option( 'auto_plugin_theme_update_emails' ) );
$records = array();
$releases = array();
$packages = array();
foreach ( $new as $slug => $body ) {
	$packages[ $slug ] = bulk_zip( $slug, $body );
	if ( 'other' === $slug ) {
		continue;
	}
	$record = new TenT\GitHubUpdater\Registry\Registration( $slug . '/main.php', 'owner', $slug . '-repository' );
	$records[ $record->plugin_basename ] = $record->to_array();
	$api = 'https://api.github.com/repos/owner/' . $slug . '-repository';
	$releases[ $slug ] = array(
		'id' => 1, 'tag_name' => 'v1.2', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-11-28T12:00:00Z',
		'assets' => array( array( 'id' => 10, 'name' => $slug . '.zip', 'state' => 'uploaded', 'size' => strlen( $packages[ $slug ] ), 'url' => $api . '/releases/assets/10', 'browser_download_url' => $record->repository_url . '/releases/download/v1.2/' . $slug . '.zip' ) ),
	);
}
$registry_filter = fn() => array( 'schema_version' => 1, 'registrations' => $records );
$active_choices = array( 'fixture/main.php', 'other/main.php', 'second/main.php' );
$auto_choices = array( 'other/main.php' );
$active_filter = fn() => $active_choices;
$auto_filter = fn() => $auto_choices;
add_filter( 'pre_option_wordpress_github_updater_registry', $registry_filter );
add_filter( 'pre_option_active_plugins', $active_filter );
add_filter( 'pre_option_auto_update_plugins', $auto_filter );
$cron_filter = fn() => array( 'version' => 2, ( time() + 3600 ) => array( 'wp_delete_temp_updater_backups' => array( md5( serialize( array() ) ) => array( 'schedule' => 'weekly', 'args' => array(), 'interval' => 604800 ) ) ) );
add_filter( 'pre_option_cron', $cron_filter );
$keep_emails = fn( $value, $previous ) => $previous;
add_filter( 'pre_update_option_auto_plugin_theme_update_emails', $keep_emails, 10, 2 );
if ( 'unregistered-github' === $scenario ) {
	add_filter( 'update_plugins_github.com', function ( $incoming, $headers, $basename ) {
		return 'other/main.php' === $basename ? array( 'slug' => 'other', 'version' => '1.2', 'package' => 'https://updates.example.test/other.zip' ) : $incoming;
	}, 10, 3 );
}
$requests = array();
$diagnostics = array();
add_action( 'wordpress_github_updater_update_check_failed', function ( $basename, $state ) use ( &$diagnostics ) { $diagnostics[$basename] = $state->code; }, 10, 2 );
add_filter( 'pre_http_request', function ( $pre, $args, $url ) use ( $scenario, $packages, $releases, &$requests ) {
	$requests[] = $url;
	if ( str_contains( $url, 'api.wordpress.org/plugins/update-check/' ) ) {
		return bulk_response( array( 'plugins' => 'unregistered-github' === $scenario ? array() : array( 'other/main.php' => array( 'slug' => 'other', 'plugin' => 'other/main.php', 'new_version' => '1.2', 'package' => 'https://updates.example.test/other.zip' ) ), 'translations' => array(), 'no_update' => array() ) );
	}
	$slug = null;
	foreach ( array( 'fixture', 'second' ) as $candidate ) {
		$api = 'https://api.github.com/repos/owner/' . $candidate . '-repository';
		if ( $url === $api ) {
			return bulk_response( array( 'full_name' => 'owner/' . $candidate . '-repository', 'private' => false ) );
		}
		if ( str_starts_with( $url, $api . '/releases?' ) ) {
			parse_str( parse_url( $url, PHP_URL_QUERY ), $query );
			return bulk_response( '1' === $query['page'] ? array( $releases[ $candidate ] ) : array() );
		}
		if ( $url === $api . '/releases/assets/10' ) {
			$slug = $candidate;
		}
	}
	if ( 'https://updates.example.test/other.zip' === $url ) {
		$slug = 'other';
	}
	if ( null === $slug || empty( $args['stream'] ) ) {
		return new WP_Error( 'fixture_no_network', 'Unexpected HTTP blocked.' );
	}
	if ( ( 'fixture' === $slug && 'managed-download-failure' === $scenario ) || ( 'other' === $slug && 'unrelated-download-failure' === $scenario ) ) {
		return new WP_Error( 'fixture_download_failure', 'Injected download failure.' );
	}
	$bytes = $packages[ $slug ];
	if ( 'fixture' === $slug && 'managed-invalid-zip' === $scenario ) {
		$bytes[0] = '!'; // Preserve metadata size; actual ZIP consistency must reject it.
	}
	file_put_contents( $args['filename'], $bytes );
	return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => '' );
}, 10, 3 );
$router = new TenT\GitHubUpdater\Updates\Native_Router();
$guard = new TenT\GitHubUpdater\Updates\Upgrade_Guard( router: $router );
$guard->register_hooks();
$router->register_hooks();
$metadata = new TenT\GitHubUpdater\Updates\Update_Metadata();
$metadata->register_hooks();
add_filter( 'upgrader_post_install', function ( $value, $extra ) use ( $scenario ) {
	if ( ( 'managed-install-failure' === $scenario && 'fixture/main.php' === ( $extra['plugin'] ?? null ) ) || ( 'unrelated-install-failure' === $scenario && 'other/main.php' === ( $extra['plugin'] ?? null ) ) ) {
		return new WP_Error( 'fixture_install_failure', 'Injected per-item installation failure.' );
	}
	return $value;
}, 99, 2 );

try {
	wp_clean_plugins_cache( false );
	wp_update_plugins( array( 'fixture_force' => true ) );
	$native = get_site_transient( 'update_plugins' );
	if ( ( $native->response['other/main.php']->package ?? null ) !== 'https://updates.example.test/other.zip' ) {
		throw new RuntimeException( 'Unregistered source changed.' );
	}
	foreach ( array( 'fixture/main.php', 'second/main.php' ) as $basename ) {
		if ( ! isset( $native->response[$basename] ) ) {
			throw new RuntimeException( 'Missing managed offer: ' . $basename . ' ' . ( $diagnostics[$basename] ?? json_encode(get_plugins()[$basename]??null) ) );
		}
	}
	$order = 'unrelated-first' === $scenario ? array( 'other/main.php', 'fixture/main.php' ) : array( 'fixture/main.php', 'other/main.php' );
	if ( 'unrelated-only' === $scenario ) {
		$order = array( 'other/main.php' );
	}
	if ( 'sandwich' === $scenario ) {
		$order[] = 'second/main.php';
	}
	$upgrader = new Plugin_Upgrader( new Bulk_Plugin_Upgrader_Skin() );
	ob_start();
	try {
		$results = $upgrader->bulk_upgrade( $order, array( 'clear_update_cache' => false ) );
	} finally {
		ob_end_clean();
	}
	if ( ! is_array( $results ) || array_keys( $results ) !== $order ) {
		throw new RuntimeException( 'Bulk result identity/order changed.' );
	}
	foreach ( $results as $basename => $result ) {
		$slug = dirname( $basename );
		$failed = ( 'fixture' === $slug && str_starts_with( $scenario, 'managed-' ) && 'managed-first' !== $scenario ) || ( 'other' === $slug && in_array( $scenario, array( 'unrelated-download-failure', 'unrelated-install-failure' ), true ) );
		if ( $failed !== is_wp_error( $result ) || ( ! $failed && ! is_array( $result ) ) ) {
			throw new RuntimeException( 'Wrong item result: ' . $basename . ' ' . ( is_wp_error( $result ) ? $result->get_error_code() : gettype( $result ) ) );
		}
		if ( $failed && str_ends_with( $scenario, 'install-failure' ) && 'fixture_install_failure' !== $result->get_error_code() ) {
			throw new RuntimeException( 'Native per-item error was replaced.' );
		}
	}
	if ( 'unrelated-only' !== $scenario ) {
		bulk_assert_ownership();
	}
	$downloads = array_values( array_filter( $requests, fn( $url ) => str_contains( $url, '/releases/assets/' ) || 'https://updates.example.test/other.zip' === $url ) );
	$expected_downloads = array_map( fn( $basename ) => 'other/main.php' === $basename ? 'https://updates.example.test/other.zip' : 'https://api.github.com/repos/owner/' . dirname( $basename ) . '-repository/releases/assets/10', $order );
	if ( $downloads !== $expected_downloads ) {
		throw new RuntimeException( 'Downloads changed order/source or attempted fallback.' );
	}
	if ( file_exists( ABSPATH . '.maintenance' ) ) {
		throw new RuntimeException( 'Bulk maintenance leaked.' );
	}
	// Core queued restoration/deletion must run before router releases request scopes.
	do_action( 'shutdown' );
	foreach ( $old as $slug => $body ) {
		$selected = in_array( $slug . '/main.php', $order, true );
		$failed = isset( $results[ $slug . '/main.php' ] ) && is_wp_error( $results[ $slug . '/main.php' ] );
		$wanted = $selected && ! $failed ? $new[ $slug ] : $body;
		if ( file_get_contents( WP_PLUGIN_DIR . '/' . $slug . '/main.php' ) !== $wanted || array_diff( scandir( WP_PLUGIN_DIR . '/' . $slug ), array( '.', '..', 'main.php' ) ) ) {
			throw new RuntimeException( 'Final installed identity/bytes mismatch: ' . $slug );
		}
	}
	if ( 1 !== count( array_keys( $requests, 'https://updates.example.test/other.zip', true ) ) || in_array( 'https://api.github.com/repos/owner/other-repository', $requests, true ) ) {
		throw new RuntimeException( 'Unrelated download was intercepted or redirected.' );
	}
	if ( glob( WP_TEMP_DIR . '/*' ) || glob( WP_CONTENT_DIR . '/upgrade-temp-backup/plugins/*' ) || ( is_dir( WP_CONTENT_DIR . '/upgrade' ) && array_diff( scandir( WP_CONTENT_DIR . '/upgrade' ), array( '.', '..', 'index.php' ) ) ) ) {
		throw new RuntimeException( 'Bulk temporary resources leaked.' );
	}
	if ( get_option( 'active_plugins' ) !== $active_choices || get_option( 'auto_update_plugins' ) !== $auto_choices ) {
		throw new RuntimeException( 'Bulk changed activation or automatic choices.' );
	}
	foreach ( bulk_lock_names() as $name ) {
		if ( null !== $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)', $name ) ) ) {
			throw new RuntimeException( 'Bulk lease leaked.' );
		}
	}
	echo 'PASS: native bulk ' . $scenario . ', exact item results/final bytes, unrelated source preserved, coordinated backups/maintenance/temp/lock cleanup and unchanged choices.' . "\n";
} finally {
	$router->shutdown();
	remove_filter( 'pre_option_wordpress_github_updater_registry', $registry_filter );
	remove_filter( 'pre_option_active_plugins', $active_filter );
	remove_filter( 'pre_option_auto_update_plugins', $auto_filter );
	remove_filter( 'pre_option_cron', $cron_filter );
	remove_filter( 'pre_update_option_auto_plugin_theme_update_emails', $keep_emails, 10 );
	if ( $actual !== array( get_option( 'active_plugins' ), get_option( 'auto_update_plugins' ), get_option( 'wordpress_github_updater_registry' ), get_option( 'cron' ), get_option( 'auto_plugin_theme_update_emails' ) ) ) {
		throw new RuntimeException( 'Actual site choices changed.' );
	}
	erase_route_fixture( $fixture );
}

function bulk_response( array $body ): array {
	return array( 'response' => array( 'code' => 200 ), 'headers' => array( 'content-type' => 'application/json' ), 'body' => json_encode( $body ) );
}
function bulk_zip( string $slug, string $body ): string {
	$name = $slug . '/main.php';
	$payload = gzdeflate( $body );
	$crc = crc32( $body );
	$local = pack( 'VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, 0, $crc, strlen( $payload ), strlen( $body ), strlen( $name ), 0 ) . $name . $payload;
	$central = pack( 'VvvvvvvVVVvvvvvVV', 0x02014b50, 788, 20, 0, 8, 0, 0, $crc, strlen( $payload ), strlen( $body ), strlen( $name ), 0, 0, 0, 0, 0100644 << 16, 0 ) . $name;
	return $local . $central . pack( 'VvvvvVVv', 0x06054b50, 0, 0, 1, 1, strlen( $central ), strlen( $local ), 0 );
}
function bulk_lock_names(): array {
	global $wpdb;
	return array( '10t-gu-upgrade:' . substr( hash( 'sha256', realpath( WP_PLUGIN_DIR ) ), 0, 48 ), '10t-gu:' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->options . ':0:wordpress_github_updater_registry' ), 0, 56 ) );
}
function bulk_assert_ownership(): void {
	global $wpdb;
	foreach ( bulk_lock_names() as $name ) {
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $name ) ) ) {
			throw new RuntimeException( 'Bulk request lost lease.' );
		}
	}
}
function erase_route_fixture( string $path ): void {
	if ( is_link( $path ) || ! is_dir( $path ) ) {
		if ( file_exists( $path ) || is_link( $path ) ) {
			unlink( $path );
		}
		return;
	}
	foreach ( scandir( $path ) as $name ) {
		if ( '.' !== $name && '..' !== $name ) {
			erase_route_fixture( $path . '/' . $name );
		}
	}
	rmdir( $path );
}
