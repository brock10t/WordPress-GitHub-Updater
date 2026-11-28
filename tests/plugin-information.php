<?php
/** Managed native details contract with production metadata components. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Updates\Plugin_Information;
require __DIR__ . '/support/handoff-environment.php';
require dirname( __DIR__ ) . '/includes/updates/class-update-metadata.php';
require dirname( __DIR__ ) . '/includes/updates/class-plugin-information.php';
function esc_html( $value ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) { $GLOBALS['hooks'][$hook] = array( $callback, $priority, $accepted ); }
function do_action( $hook, ...$args ) { $GLOBALS['diagnostics'][] = $args; }
$hooks = array(); $diagnostics = array(); reset_handoff();
$information = new Plugin_Information();
$args = (object) array( 'slug' => 'fixture' );
try {
	$information->register_hooks();
	assert_zip( 3 === $hooks['plugins_api'][2], 'Native API filter registers three arguments' );
	$prior = (object) array( 'name' => 'Unrelated WordPress.org response' );
	foreach ( array( array( 'query_plugins', $args ), array( 'plugin_information', (object) array( 'slug' => 'other' ) ), array( 'plugin_information', (object) array( 'slug' => 'Fixture' ) ), array( 'plugin_information', (object) array( 'slug' => array() ) ) ) as [$action, $query] ) {
		assert_zip( $prior === $information->information( $prior, $action, $query ) && array() === $http, 'Other actions/slugs and malformed arguments preserve input without HTTP' );
	}
	$plugins['fixture/main.php']['Name'] = '<script>alert(1)</script> Fixture';
	$before = serialize( $options );
	$info = $information->information( $prior, 'plugin_information', $args );
	assert_zip( is_object( $info ) && ! $info instanceof WP_Error && '1.2' === $info->version && 'fixture' === $info->slug, 'Managed details override unrelated prior object with selected current version' );
	assert_zip( ! str_contains( $info->name, '<script>' ) && str_contains( $info->name, '&lt;script&gt;' ), 'Installed raw name escaped for native title rendering' );
	assert_zip( $record->repository_url === $info->homepage && str_contains( $info->sections['changelog'], $record->repository_url . '/releases' ), 'Details lead to registered repository releases' );
	assert_zip( true === $info->external && '' === $info->download_link && ! isset( $info->tested, $info->requires_php ) && array() === $temps, 'No WordPress.org rating identity, unsupported compatibility claims, install action or download' );
	$calls = count( $http ); $plugins['fixture/main.php']['Version'] = '1.2.0';
	assert_zip( '1.2.0' === $information->information( false, 'plugin_information', $args )->version && $calls === count( $http ), 'Current installed version details reuse completed metadata comparison' );
	$plugins['fixture/main.php']['UpdateURI'] = 'https://github.com/owner/conflict';
	$failure = $information->information( $prior, 'plugin_information', $args );
	assert_zip( $failure instanceof WP_Error && 'github_updater_plugin_information_unavailable' === $failure->get_error_code() && $calls === count( $http ), 'Changed registration readiness withholds details and prevents WordPress.org fallback' );
	assert_zip( serialize( $options ) === $before, 'Native details never edit registry/activation choices' );
	$plugins['fixture/main.php']['UpdateURI'] = $record->repository_url;
	$plugins['fixture/main.php']['Version'] = '1.0'; reset_handoff(); $release['tag_name'] = 'malformed';
	assert_zip( $information->information( false, 'plugin_information', $args ) instanceof WP_Error, 'Failed remote selection cannot render installed version as healthy details' );
	$storage->save( array() );
	assert_zip( $prior === $information->information( $prior, 'plugin_information', $args ), 'Deregistered slug immediately resumes unrelated lookup' );
	$options['wordpress_github_updater_registry'] = array( 'schema_version' => 99 );
	assert_zip( $information->information( false, 'plugin_information', $args ) instanceof WP_Error, 'Unreadable registry cannot authorize WordPress.org fallback' );
	echo "PASS: native managed details identity, safe rendering, selected/current versions, unrelated lookup preservation, failed-check fallback prevention and no downloads/writes.\n";
} finally {
	unlink( $zip ); unlink( $root . '/fixture/main.php' ); rmdir( $root . '/fixture' ); rmdir( $root );
}
