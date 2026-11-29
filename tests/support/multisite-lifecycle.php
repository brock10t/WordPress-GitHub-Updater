<?php
/** Managed normal/network-only plugin activation phases in the private real network. */
use TenT\GitHubUpdater\Registry\Registry;
use TenT\GitHubUpdater\Registry\Option_Storage;

ms_fixture_assert(isset($state,$phase,$registry,$new_plugin,$handler),'Owned lifecycle worker required.');
$network_only='network-only-fixture/main.php';
$network_body="<?php\n/*\nPlugin Name: Network-only fixture\nVersion: 1.0\nNetwork: true\nUpdate URI: https://github.com/owner/network-only-fixture\n*/\n\$GLOBALS['network_only_fixture_executed']=true;\n";
$registry_hash=static function(){ $data=get_site_option(Option_Storage::OPTION_NAME);if(is_array($data)&&isset($data['registrations'])){ksort($data['registrations']);}return hash('sha256',serialize($data)); };
$local_choices=static fn()=>array(get_blog_option(1,'active_plugins',array()),get_blog_option($state['second_blog'],'active_plugins',array()));
$native_row=static function(string $plugin): ?string {
 $_SERVER['HTTP_HOST']=wp_parse_url(network_home_url(),PHP_URL_HOST);
 set_current_screen(is_network_admin()?'plugins-network':'plugins');
 WP_Plugin_Dependencies::initialize();$native_table=_get_list_table('WP_Plugins_List_Table');$native_table->prepare_items();
 if(!isset($native_table->items[$plugin])){return null;}
 ob_start();try{$native_table->single_row(array($plugin,$native_table->items[$plugin]));return html_entity_decode(ob_get_contents(),ENT_QUOTES);}finally{ob_end_clean();}
};
$transition_denials=static function()use($preferences,$local_choices,$registry_hash,$new_plugin,$network_only,$registry,$make_zip): void {
 // Real Multisite, actual immutable headers and complete ZIP checks; no extraction/replacement.
 foreach(array('github/class-release-tag.php','github/class-version-comparison.php','packages/class-archive-manifest.php','packages/class-zip-inspector.php','packages/class-zip-contents.php','packages/class-plugin-headers.php','packages/class-packaged-plugin.php','packages/class-replacement-check.php')as$file){require_once WP_PLUGIN_DIR.'/wordpress-github-updater/includes/'.$file;}
 WP_Filesystem(false,WP_PLUGIN_DIR);$before=$preferences();$before_local=$local_choices();$before_registry=$registry_hash();
 foreach(array($new_plugin,$network_only)as$plugin){
  $body=file_get_contents(WP_PLUGIN_DIR.'/'.$plugin);$hash=hash('sha256',$body);
  $changed=str_replace('Version: 1.0','Version: 1.1',$body);
  $changed=$plugin===$new_plugin?str_replace("*/","Network: true\n*/",$changed):str_replace('Network: true','Network: false',$changed);
  $temporary=tempnam(WP_TEMP_DIR,'network-change-');
  try{file_put_contents($temporary,$make_zip($plugin,$changed));$result=(new TenT\GitHubUpdater\Packages\Replacement_Check())->check($temporary,$registry->get($plugin),'v1.1');ms_fixture_assert(is_wp_error($result)&&'github_updater_replacement_network'===$result->get_error_code(),'Changed network-only requirement passed replacement preflight.');}
  finally{unlink($temporary);}
  ms_fixture_assert(hash_file('sha256',WP_PLUGIN_DIR.'/'.$plugin)===$hash,'Read-only preflight changed installed source.');
 }
 ms_fixture_assert($preferences()===$before&&$local_choices()===$before_local&&$registry_hash()===$before_registry,'Read-only transition checks changed native choices or registry.');
};
if('lifecycle-site-activate'===$phase){
 ms_fixture_assert(!is_network_admin()&&1===get_current_blog_id(),'Site activation request context incorrect.');
 $state['lifecycle_original_auto']=get_site_option('auto_update_plugins',array());$state['lifecycle_original_menu']=get_site_option('menu_items',array());
 // A new, explicitly owned fixture; never rewrite the installed normal plugin.
 mkdir(WP_PLUGIN_DIR.'/network-only-fixture');file_put_contents(WP_PLUGIN_DIR.'/'.$network_only,$network_body);wp_clean_plugins_cache(false);
 // Registration requires Network Admin; run the real handler in the dedicated next phase instead.
 $state['lifecycle_registry_before']=$registry_hash();
 update_site_option('menu_items',array('plugins'=>false));
 switch_to_blog($state['second_blog']);wp_set_current_user($state['site_admin_id']);
 ms_fixture_assert(!is_super_admin()&&!current_user_can('activate_plugin',$new_plugin),'Disabled Plugins menu granted site activation.');
 wp_set_current_user($state['admin_id']);update_site_option('menu_items',array('plugins'=>true));wp_set_current_user($state['site_admin_id']);
 ms_fixture_assert(current_user_can('activate_plugin',$new_plugin)&&!current_user_can('update_plugins')&&!current_user_can('manage_network_plugins'),'Native site plugin permission boundaries incorrect.');
 ms_fixture_assert(!is_plugin_active($new_plugin)&&!is_plugin_active_for_network($new_plugin),'Normal fixture was already active.');
 $result=activate_plugin($new_plugin,'',false);
 ms_fixture_assert(!is_wp_error($result)&&is_plugin_active($new_plugin)&&!is_plugin_active_for_network($new_plugin)&&!empty($GLOBALS['network_fixture_executed']),'Native per-site activation failed.');
 ms_fixture_assert(in_array($new_plugin,get_option('active_plugins',array()),true),'Site-only native option missing.');restore_current_blog();
 ms_fixture_assert(!is_plugin_active($new_plugin)&&$registry_hash()===$state['lifecycle_registry_before'],'Site activation propagated or edited registry.');
 echo "PASS: actual site administrator respects disabled/enabled Plugins menu policy; normal plugin explicitly activated on site2 only, registry unchanged.\n";
}elseif('lifecycle-site-read'===$phase){
 ms_fixture_assert(!is_network_admin()&&get_current_blog_id()===$state['second_blog']&&!empty($GLOBALS['network_fixture_executed']),'Fresh second-site bootstrap did not load its active plugin.');
 wp_set_current_user($state['site_admin_id']);
 $row=$native_row($new_plugin);ms_fixture_assert(is_string($row)&&str_contains($row,'action=deactivate')&&!str_contains($row,'networkwide=1')&&!str_contains($row,'toggle-auto-update'),'Native site controls replaced or exposed network auto choices.');
 $only_row=$native_row($network_only);ms_fixture_assert(null===$only_row||!str_contains($only_row,'action=activate'),'Site Plugins table offers activation of network-only fixture.');
 ms_fixture_assert(!is_plugin_active_for_network($new_plugin)&&!in_array($new_plugin,get_blog_option(1,'active_plugins',array()),true),'Per-site state leaked to network/main site.');
 ms_fixture_assert($registry_hash()===$state['lifecycle_registry_before'],'Fresh site bootstrap edited registry.');
 echo "PASS: fresh real site2 request loads site-active managed plugin, native local deactivation remains and network-only/auto controls stay restricted.\n";
}elseif('lifecycle-network-activate'===$phase){
 ms_fixture_assert(is_network_admin()&&empty($GLOBALS['network_fixture_executed']),'Main request unexpectedly loaded site2-only plugin.');
 $handler('register',$fields('register',$network_only)+array('repository_url'=>'https://github.com/owner/network-only-fixture'));
 $state['lifecycle_registry_expected']=$registry_hash();
 update_site_option('auto_update_plugins',array($managed,$new_plugin,$network_only));
 $state['lifecycle_auto_expected']=get_site_option('auto_update_plugins');$before_local=$local_choices();
 $result=activate_plugin($new_plugin,'',true);ms_fixture_assert(!is_wp_error($result)&&is_plugin_active_for_network($new_plugin),'Normal managed network activation failed.');
 $result=activate_plugin($network_only,'',false);ms_fixture_assert(!is_wp_error($result)&&is_plugin_active_for_network($network_only)&&!empty($GLOBALS['network_only_fixture_executed']),'Network-only managed activation was not promoted by core.');
 ms_fixture_assert($local_choices()===$before_local&&!in_array($network_only,get_blog_option(1,'active_plugins',array()),true)&&!in_array($network_only,get_blog_option($state['second_blog'],'active_plugins',array()),true),'Network activation rewrote local activation choices.');
 $handler('check',$fields('check',$managed));
 ms_fixture_assert($registry_hash()===$state['lifecycle_registry_expected']&&get_site_option('auto_update_plugins')===$state['lifecycle_auto_expected'],'Check changed active plugin registry/auto preference.');
 echo "PASS: superadmin explicitly network-activates normal managed plugin and core promotes managed Network:true plugin, preserving local choices/registry/auto flags through Check now.\n";
}elseif('lifecycle-network-read'===$phase){
 ms_fixture_assert(is_network_admin()&&!empty($GLOBALS['network_fixture_executed'])&&!empty($GLOBALS['network_only_fixture_executed']),'Fresh network request did not load both network-active managed plugins.');
 foreach(array(1,$state['second_blog'])as$blog){switch_to_blog($blog);ms_fixture_assert(is_plugin_active($new_plugin)&&is_plugin_active($network_only)&&get_site_option('auto_update_plugins')===$state['lifecycle_auto_expected'],'Network choices not shared across sites.');restore_current_blog();}
 require_once ABSPATH.'wp-admin/includes/update.php';wp_update_plugins(array('fixture_force'=>true));
 $row=$native_row($new_plugin);ms_fixture_assert(is_string($row)&&str_contains($row,'Network Deactivate')&&str_contains($row,'action=deactivate')&&str_contains($row,'plugin='.urlencode($new_plugin))&&get_current_screen()->in_admin('network'),'Native Network Deactivate control missing.');
 if(wp_is_auto_update_enabled_for_type('plugin')){ms_fixture_assert(str_contains($row,'Disable auto-updates'),'Network auto preference not represented by native control.');}
 $transition_denials();
 $before_choices=$preferences();$before_local=$local_choices();$before_registry=$registry_hash();
 $handler('remove',$fields('remove',$new_plugin));
 ms_fixture_assert(is_wp_error($registry->get($new_plugin))&&$preferences()===$before_choices&&$local_choices()===$before_local&&is_file(WP_PLUGIN_DIR.'/'.$new_plugin),'Deregistration changed an active plugin or native choices.');
 $handler('register',$fields('register',$new_plugin)+array('repository_url'=>'https://github.com/owner/new-network-fixture'));
 ms_fixture_assert($preferences()===$before_choices&&$local_choices()===$before_local&&$registry_hash()===$before_registry,'Active re-registration changed native choices or registry identity.');
 echo "PASS: fresh network bootstrap/native network controls, shared auto flags and active deregistration/re-registration; both Network requirement transitions rejected after real ZIP validation, no source/choice/registry writes.\n";
}elseif('other-network-lifecycle'===$phase){
 ms_fixture_assert(2===get_current_network_id()&&!is_plugin_active($new_plugin)&&!is_plugin_active($network_only)&&empty($GLOBALS['network_fixture_executed'])&&empty($GLOBALS['network_only_fixture_executed']),'First-network activation leaked to second network.');
 ms_fixture_assert(array()===get_site_option('auto_update_plugins',array())&&count($registry->all())===1,'First-network auto choices or registry leaked to second network.');
 echo "PASS: fresh second-network request sees neither managed network activation nor first-network automatic-update choices.\n";
}elseif('lifecycle-network-deactivate'===$phase){
 $before_local=$local_choices();$before_registry=$registry_hash();$before_auto=get_site_option('auto_update_plugins');
 deactivate_plugins(array($new_plugin,$network_only),false,true);
 ms_fixture_assert(!is_plugin_active_for_network($new_plugin)&&!is_plugin_active_for_network($network_only)&&$local_choices()===$before_local,'Native network deactivation rewrote local choices.');
 ms_fixture_assert(!is_plugin_active($new_plugin),'Main site remains active after network deactivation.');switch_to_blog($state['second_blog']);ms_fixture_assert(is_plugin_active($new_plugin)&&!is_plugin_active($network_only),'Pre-existing site2 activation not preserved.');restore_current_blog();
 ms_fixture_assert($registry_hash()===$before_registry&&get_site_option('auto_update_plugins')===$before_auto,'Network deactivation edited registry/auto choices.');
 echo "PASS: native network deactivation preserves pre-existing site2 activation, registration and auto-update preferences.\n";
}elseif('lifecycle-site-deactivate'===$phase){
 ms_fixture_assert(!is_network_admin()&&get_current_blog_id()===$state['second_blog']&&!empty($GLOBALS['network_fixture_executed'])&&empty($GLOBALS['network_only_fixture_executed']),'Fresh local fallback bootstrap incorrect.');
 wp_set_current_user($state['site_admin_id']);ms_fixture_assert(current_user_can('deactivate_plugin',$new_plugin),'Ordinary site administrator cannot use native local deactivation.');
 $before_registry=$registry_hash();$before_auto=get_site_option('auto_update_plugins');deactivate_plugins($new_plugin,false,false);
 ms_fixture_assert(!is_plugin_active($new_plugin)&&!in_array($new_plugin,get_option('active_plugins',array()),true)&&$registry_hash()===$before_registry&&get_site_option('auto_update_plugins')===$before_auto,'Native local deactivation changed shared choices/registry.');
 echo "PASS: ordinary administrator natively deactivates remaining local plugin without touching network registry/auto choices.\n";
}elseif('lifecycle-reset'===$phase){
 ms_fixture_assert(empty($GLOBALS['network_fixture_executed'])&&empty($GLOBALS['network_only_fixture_executed']),'Fresh inactive request executed managed fixture PHP.');
 ms_fixture_assert(!in_array($new_plugin,get_blog_option($state['second_blog'],'active_plugins',array()),true),'Site-local activation survived deactivation.');
 $transition_denials();
 $handler('remove',$fields('remove',$network_only));
 ms_fixture_assert($registry_hash()===$state['lifecycle_registry_before'],'Explicit network-only fixture deregistration changed original records.');
 update_site_option('auto_update_plugins',$state['lifecycle_original_auto']);update_site_option('menu_items',$state['lifecycle_original_menu']);
 echo "PASS: fresh inactive bootstrap stays inactive and both Network transitions still reject; explicit fixture deregistration and test preference restoration preserve original managed records.\n";
}
