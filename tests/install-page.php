<?php
namespace TenT\GitHubUpdater\Installation { function time(): int { return $GLOBALS['service_now']; } }
namespace {
/** Admin boundaries plus actual composed inspection; HTTP/auth/storage are doubles. */
require __DIR__ . '/support/review-service-environment.php';
require dirname( __DIR__ ) . '/includes/admin/class-install-page.php';
use TenT\GitHubUpdater\Admin\Install_Page;
use TenT\GitHubUpdater\Installation\Review_Result;
use TenT\GitHubUpdater\Installation\Review_Service;
function wp_unslash( $value ) { return stripslashes( $value ); }
function esc_html( $value ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_html__( $value, $domain ) { return esc_html( $value ); }
function wp_nonce_field( $action ) { echo '<input name="_wpnonce" value="' . esc_attr( 'nonce:' . $action ) . '">'; }
function submit_button( $label ) { echo '<button>' . esc_html( $label ) . '</button>'; }
function admin_url( $path ) { return 'https://local.test/wp-admin/' . $path; }
function network_admin_url( $path ) { return 'https://local.test/wp-admin/network/' . $path; }
function add_action( $hook, $callback ) { $GLOBALS['page_hooks'][$hook] = $callback; }
function add_plugins_page( ...$args ) { $GLOBALS['page_menu'] = $args; return 'plugins_page_' . Install_Page::SLUG; }
function wp_die( $message, $title, $args ) { throw new RuntimeException( 'denied:' . $args['response'] ); }
function is_plugin_active( $basename ) { return $GLOBALS['page_active'] ?? false; }
function wp_nonce_url( $url, $action ) { return $url . '&_wpnonce=' . rawurlencode( 'nonce:' . $action ); }
function wp_safe_redirect( $url, $status ) { $GLOBALS['page_redirect'] = array( $url, $status ); throw new RuntimeException( 'redirect' ); }
define( 'MINUTE_IN_SECONDS', 60 );
function page_capture( callable $callback ): string { ob_start(); try { $callback(); return ob_get_contents(); } finally { ob_end_clean(); } }
function page_error( $result, $suffix ): void { service_error( $result, 'github_updater_install_admin_' . $suffix ); }
try {
 service_reset(); $page = new Install_Page(); $page_hooks = array(); $page->register_hooks(); $page->add_menu();
 assert_zip( isset( $page_hooks['admin_menu'], $page_hooks['admin_post_10t_gu_install'] ) && isset( $page_hooks['load-plugins_page_' . Install_Page::SLUG] ) && count( $page_hooks ) === 3 && $page_menu[2] === 'install_plugins', 'Authenticated single-site hooks and install capability menu' );
 $safe_error = new ReflectionMethod( $page, 'safe_error' );
 foreach ( array( 'github_updater_install_no_releases' => 'No stable published release', 'github_updater_install_check_filesystem' => 'direct WordPress filesystem', 'github_updater_install_destination_root' => 'writable, canonical' ) as $code => $copy ) {
  $message = $safe_error->invoke( $page, new WP_Error( $code, '<script>remote secret</script>', array( 'secret' => 'private' ) ), 'inspect' );
  assert_zip( str_contains( $message, $copy ) && ! str_contains( $message, 'secret' ) && ! str_contains( $message, '<script>' ), 'Actionable fixed error copy: ' . $code );
 }
 $post = array( '_wpnonce' => $preview_nonce, 'repository_url' => $url );
 $service_admin = false; page_error( $page->process_request( 'inspect', $post, 'POST' ), 'forbidden' ); $service_admin = true;
 $handoff_permissions['update_plugins'] = false; page_error( $page->process_request( 'inspect', $post, 'POST' ), 'forbidden' ); $handoff_permissions = array();
 page_error( $page->process_request( 'inspect', $post, 'GET' ), 'method' );
 page_error( $page->process_request( 'other', $post, 'POST' ), 'method' );
 foreach ( array( array( '_wpnonce' => array(), 'repository_url' => $url ), array( '_wpnonce' => $preview_nonce, 'repository_url' => array() ), array( '_wpnonce' => $preview_nonce, 'repository_url' => str_repeat( 'x', 2049 ) ) ) as $bad ) { page_error( $page->process_request( 'inspect', $bad, 'POST' ), 'input' ); }
 page_error( $page->process_request( 'inspect', array( '_wpnonce' => 'bad', 'repository_url' => $url ), 'POST' ), 'nonce' );
 page_error( $page->process_request( 'install', array( '_wpnonce' => 'bad', 'review_token' => '../invalid' ), 'POST' ), 'input' );
 page_error( $page->process_request( 'install', array( '_wpnonce' => $preview_nonce, 'review_token' => str_repeat( 'a', 64 ) ), 'POST' ), 'nonce' );
 assert_zip( array() === $http && array() === $options, 'Form rejection precedes network/storage/native install' );
 require_once __DIR__ . '/support/admin-markup.php';
 $html = page_capture( fn() => $page->render() ); check_admin_markup( $html );
 assert_zip( str_contains( $html, 'plugins.php?page=' . Install_Page::SLUG ) && str_contains( $html, '10t_gu_inspect' ) && ! str_contains( $html, 'review_token' ) && array() === $http, 'GET renders only inspection form without fetching or consuming review' );
 $zip_body = zip_bytes( array( array( 'body' => str_replace( 'Plugin Name: Fixture', 'Plugin Name: <script>alert(1)</script>', $source ) ) ) ); $release['assets'][0]['size'] = strlen( $zip_body );
 $preview = $page->process_request( 'inspect', $post + array( 'basename' => 'evil/main.php', 'package' => 'https://evil.test/' ), 'POST' );
 assert_zip( $preview instanceof Review_Result, 'Page composes full protected inspection' );
 $html = page_capture( fn() => $page->render_review( $preview ) ); check_admin_markup( $html ); $token = $preview->review->token;
 assert_zip( str_contains( $html, '&lt;script&gt;alert(1)&lt;/script&gt;' ) && ! str_contains( $html, '<script>' ) && str_contains( $html, 'fixture/main.php' ) && str_contains( $html, 'fixture.zip' ), 'All package identity is escaped and discovered, ignoring posted identities' );
 assert_zip( str_contains( $html, 'name="review_token" value="' . $token . '"' ) && str_contains( $html, Review_Service::confirmation_action( $token ) ) && ! str_contains( serialize( $options ), $token ) && ! str_contains( $html, '?review_token=' ), 'Raw token only in POST response/form, hashed storage and token-bound native nonce' );
 // Real menu lifecycle prepares the review before headers, then renders without a second fetch.
 $_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = $post; $menu_page = new Install_Page(); $menu_page->inspect_request(); $calls = count( $http );
 $menu_html = page_capture( fn() => $menu_page->render() ); assert_zip( str_contains( $menu_html, 'Review plugin installation' ) && count( $http ) === $calls, 'Load hook prepares review before native header, menu callback only renders' );
 $_SERVER['REQUEST_METHOD'] = 'GET';
 $service_now += 900;
 try { page_capture( fn() => $page->render_review( $preview ) ); throw new RuntimeException( 'Expired render allowed' ); } catch ( RuntimeException $e ) { assert_zip( 'denied:403' === $e->getMessage(), 'Expired review denied' ); }
 $service_now -= 900;
 // Invalid repository gets a fixed redirect and safe one-time notice; no remote text.
 $_SERVER['REQUEST_METHOD'] = 'POST'; $_POST = array( '_wpnonce' => $preview_nonce, 'repository_url' => 'https://evil.test/<script>secret</script>' );
 try { $page->inspect_request(); } catch ( RuntimeException $e ) { assert_zip( 'redirect' === $e->getMessage(), 'Error uses redirect' ); }
 assert_zip( $page_redirect === array( 'https://local.test/wp-admin/plugins.php?page=' . Install_Page::SLUG, 303 ), 'Only fixed local redirect with 303' );
 $_SERVER['REQUEST_METHOD'] = 'GET';
 $html = page_capture( fn() => $page->render() ); assert_zip( str_contains( $html, 'notice-error' ) && ! str_contains( $html, 'secret' ), 'Safe error notice excludes untrusted input' );
 assert_zip( ! str_contains( page_capture( fn() => $page->render() ), 'notice-error' ), 'Notice consumed once' );
 // Seed success for an actually registered installed key; native activation is a separate nonce link.
 $options = array(); $storage->save( array( $record->plugin_basename => $record ) ); $plugins = array( $record->plugin_basename => array( 'Name' => 'Fixture', 'Version' => '1.2', 'UpdateURI' => $url ) );
 $notice_key = ( new ReflectionMethod( $page, 'notice_key' ) )->invoke( $page );
 $success_notice = array( 'success' => true, 'message' => 'Installed <safe>', 'basename' => $record->plugin_basename );
 set_site_transient( $notice_key, $success_notice, 60 ); $html = page_capture( fn() => $page->render() );
 assert_zip( str_contains( $html, 'Installed &lt;safe&gt;' ) && str_contains( $html, 'action=activate&amp;plugin=fixture%2Fmain.php' ) && str_contains( $html, 'activate-plugin_fixture%2Fmain.php' ), 'Optional native activation link exact basename and nonce; no activation performed' );
 foreach ( array( 'active', 'capability' ) as $deny ) {
  $page_active = 'active' === $deny; $handoff_permissions['activate_plugin'] = 'capability' !== $deny; set_site_transient( $notice_key, $success_notice, 60 );
  assert_zip( ! str_contains( page_capture( fn() => $page->render() ), 'action=activate' ), 'No activation offer if active or denied' );
 }
 $page_active = false; $handoff_permissions = array(); $multisite = true; $service_network_admin = false;
 page_error( $page->process_request( 'inspect', $post, 'POST' ), 'forbidden' ); $service_network_admin = true; $post['_wpnonce'] = 'nonce:' . Review_Service::preview_action(); $page_hooks = array(); $page->register_hooks();
 assert_zip( isset( $page_hooks['network_admin_menu'], $page_hooks['network_admin_edit_10t_gu_install'] ) && count( $page_hooks ) === 2, 'Network actions use edit.php hooks' );
 $html = page_capture( fn() => $page->render() ); assert_zip( str_contains( $html, 'network/plugins.php?page=' . Install_Page::SLUG ) && ! str_contains( $html, 'admin-post.php' ) && ! str_contains( $html, 'notice-success' ), 'Network form route and notice scope isolation' );
 service_reset(); $network_preview = $page->process_request( 'inspect', $post, 'POST' );
 assert_zip( $network_preview instanceof Review_Result, 'Network inspection succeeds in authorized doubled context' );
 $html = page_capture( fn() => $page->render_review( $network_preview ) ); assert_zip( str_contains( $html, 'network/edit.php?action=10t_gu_install' ) && ! str_contains( $html, 'admin-post.php' ), 'Network confirmation uses edit.php action' );
 $handoff_permissions['manage_network_plugins'] = false; page_error( $page->process_request( 'inspect', $post, 'POST' ), 'forbidden' ); $handoff_permissions = array();
 assert_zip( ! file_exists( $root . '/fixture' ) && array() === $wpdb->held, 'Inspection/rendering never installs or leaks leases' );
 echo "PASS: installation admin context/caps/POST/nonces/types, composed inspection, escaped identity, secret handling, fixed redirects, one-time notices and optional native activation links; network routes doubled.\n";
} finally { unlink( $zip ); unlink( $root . '/baseline/main.php' ); rmdir( $root . '/baseline' ); rmdir( $root ); }
}
