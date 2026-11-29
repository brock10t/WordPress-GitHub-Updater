<?php
/** Shared administration boundary doubles, no automatic fixture mutations. */
require __DIR__ . '/registry-environment.php';
require dirname(__DIR__, 2) . '/includes/admin/class-registry-page.php';
function wp_safe_remote_get(...$args) { throw new RuntimeException('Registry view attempted HTTP'); }
function is_admin() { return $GLOBALS['admin_context']; }
function is_network_admin() { return $GLOBALS['network_context']; }
function wp_unslash($value) { return stripslashes($value); }
function wp_verify_nonce($nonce, $action) { return $nonce === 'nonce:' . $action; }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_html__($value, $domain) { return esc_html($value); }
function esc_url($value) { return esc_attr($value); }
function add_action($hook, $callback) { $GLOBALS['hooks'][$hook][] = $callback; }
function add_plugins_page(...$arguments) { $GLOBALS['menus'][] = $arguments; }
function admin_url($path) { return 'https://example.test/wp-admin/' . $path; }
function network_admin_url($path) { return 'https://example.test/wp-admin/network/' . $path; }
function get_current_blog_id() { return $GLOBALS['admin_blog'] ?? 1; }
function wp_get_session_token() { return $GLOBALS['admin_session'] ?? 'admin-fixture-session'; }
function get_current_user_id() { return $GLOBALS['admin_actor'] ?? 17; }
function wp_nonce_field($action, $name = '_wpnonce', $referer = true, $display = true) {
 $field = '<input type="hidden" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" value="' . esc_attr('nonce:' . $action) . '">';
 if ($display) { echo $field; }
 return $field;
}
function submit_button($text, $type = '', $name = '', $wrap = true, $attributes = array()) {
 $attributes = array_merge(array('id' => $name), $attributes);
 echo '<button';
 foreach ($attributes as $key => $value) { echo ' ' . esc_attr($key) . '="' . esc_attr($value) . '"'; }
 echo '>' . esc_html($text) . '</button>';
}
function wp_die($message, $title, $args) { throw new RuntimeException('denied:' . $args['response']); }

