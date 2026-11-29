<?php
/** Forced metadata check, native invalidation and mutation/context races, with doubles. */
use TenT\GitHubUpdater\Admin\Manual_Check;
use TenT\GitHubUpdater\GitHub\Release_Check;
require __DIR__ . '/support/handoff-environment.php';
require dirname( __DIR__ ) . '/includes/admin/class-manual-check.php';
function is_admin() { return $GLOBALS['manual_admin'] ?? true; }
function is_network_admin() { return $GLOBALS['manual_network_admin'] ?? false; }
function get_current_user_id() { return 17; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
$replacement_plugins_cache_clean = function ( $clear ) { if ( $clear && ! ( $GLOBALS['manual_fail_clear'] ?? false ) ) { unset( $GLOBALS['cache']['update_plugins'] ); } };
$manual = new Manual_Check();
$baseline_options = $options;
function manual_reset(): void {
 $GLOBALS['options'] = $GLOBALS['baseline_options']; $GLOBALS['plugins'] = array('fixture/main.php'=>array('Version'=>'1.0','UpdateURI'=>'https://github.com/owner/repository'));
 $GLOBALS['handoff_permissions'] = array(); $GLOBALS['manual_admin'] = true; $GLOBALS['manual_network_admin'] = false; $GLOBALS['multisite'] = false;
 $GLOBALS['manual_fail_clear'] = false; unset( $GLOBALS['handoff_http_observer'] ); reset_handoff();
 $GLOBALS['cache']['update_plugins'] = (object) array('response'=>array('fixture/main.php'=>(object)array('new_version'=>'99.0'),'unrelated/main.php'=>(object)array('new_version'=>'3.0')));
}
function manual_error( $result, $code ): void { assert_zip($result instanceof WP_Error && $result->get_error_code() === $code, 'Expected '.$code.', got '.($result instanceof WP_Error?$result->get_error_code():'success')); }
try {
 manual_reset();
 (new Release_Check())->get($record); $before=count($http); $saved=$options;
 assert_zip(true===$manual->run($record->plugin_basename) && count($http)===$before+3 && !isset($cache['update_plugins']), 'Explicit check bypasses warm cache and invalidates entire native cache without checking other providers');
 assert_zip($options===$saved && array()===$temps && array()===$wpdb->held, 'No registry writes, asset requests or leaked leases');
 manual_reset(); $manual_admin=false; $native=$cache['update_plugins'];
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_forbidden');
 assert_zip(array()===$http && $cache['update_plugins']===$native,'Unauthorized request does not fetch or invalidate');
 manual_reset(); manual_error($manual->run('missing/main.php'),'github_updater_plugin_not_registered'); assert_zip(array()===$http && isset($cache['update_plugins']),'Unregistered request does not invalidate');
 manual_reset(); $plugins['fixture/main.php']['UpdateURI']='';
 manual_error($manual->run($record->plugin_basename),'github_updater_missing_update_uri'); assert_zip(array()===$http && !isset($cache['update_plugins']),'Local header failure invalidates stale native offers without HTTP');
 manual_reset(); $manual_fail_clear=true;
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_cache'); assert_zip(isset($cache['update_plugins']),'Native invalidation failure is reported');
 manual_reset(); $handoff_http_observer=function(){ $GLOBALS['plugins']['fixture/main.php']['Version']='2.0'; };
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_changed'); assert_zip(!isset($cache['update_plugins']),'Changed installed state never reports successful comparison');
 manual_reset(); $handoff_http_observer=function(){ $GLOBALS['options']=array(); };
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_changed'); assert_zip(!isset($cache['update_plugins']),'Removed registration invalidates old offers');
 manual_reset(); $handoff_http_observer=function(){ $other=new TenT\GitHubUpdater\Registry\Registration('other/main.php','owner','repository'); $GLOBALS['options']['wordpress_github_updater_registry']['registrations']['other/main.php']=$other->to_array(); };
 manual_error($manual->run($record->plugin_basename),'github_updater_repository_already_registered'); assert_zip(!isset($cache['update_plugins']),'Fresh registry conflict blocks successful completion');
 manual_reset(); $handoff_http_observer=function(){ $GLOBALS['handoff_permissions']['update_plugins']=false; };
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_forbidden'); assert_zip(isset($cache['update_plugins']),'Lost capability prevents subsequent native-cache mutation');
 manual_reset(); $handoff_http_observer=function(){ throw new RuntimeException('REMOTE_SECRET'); };
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_failed'); assert_zip(!isset($cache['update_plugins']) && array()===$wpdb->held,'Thrown HTTP callback returns fixed failure, clears native cache, releases lock');
 manual_reset(); (new Release_Check())->get($record); $key=array_values(array_filter(array_keys($cache),fn($key)=>str_starts_with($key,'10t_gu_releases_v2_')))[0];
 unset($cache[$key]); $cooldown=array('created_at'=>time(),'until'=>time()+120,'error'=>array('code'=>'github_updater_api_rate_limited','message'=>'REMOTE_SECRET','data'=>array('retry_at'=>time()+120)));
 $cache[$key.'_cooldown']=$cooldown; $before=count($http);
 manual_error($manual->run($record->plugin_basename),'github_updater_api_rate_limited');
 assert_zip(count($http)===$before && $cache[$key.'_cooldown']===$cooldown && !isset($cache['update_plugins']),'Forced check honors cooldown without new HTTP, preserves marker and clears old offer');
 manual_reset(); $multisite=true; $manual_network_admin=false;
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_forbidden'); $manual_network_admin=true; $handoff_permissions['manage_network_plugins']=false;
 manual_error($manual->run($record->plugin_basename),'github_updater_manual_check_forbidden');
 echo "PASS: forced single-registration metadata, no assets/registry writes, cooldowns, native cache invalidation/failure, local/state/context races and exceptions; network authorization doubled.\n";
} finally { unlink($zip); unlink($root.'/fixture/main.php'); rmdir($root.'/fixture'); rmdir($root); }
