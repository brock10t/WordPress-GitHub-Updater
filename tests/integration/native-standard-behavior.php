<?php
/**
 * Opt-in native single-site plugin lifecycle and provider-coexistence verification.
 * Usage: php tests/integration/native-standard-behavior.php /absolute/disposable/wp
 * Uses separate real fixture options and an owned shadow plugin/content tree.
 * Never run on production. HTTP and current-user selection are process-local fixtures.
 *
 * @package TenTGitHubUpdater
 */
$wordpress_root = isset($argv[1]) ? realpath($argv[1]) : false;
if (false === $wordpress_root || !is_file($wordpress_root.'/wp-load.php') || !is_file($wordpress_root.'/wp-config.php')) {
 fwrite(STDERR,"Usage: php tests/integration/native-standard-behavior.php /absolute/disposable/wp\n"); exit(2);
}
function erase_standard_fixture(string $path): void {
 if (is_link($path) || !is_dir($path)) { if(file_exists($path)||is_link($path)){unlink($path);}return; }
 foreach(scandir($path) as $name){if('.'!==$name&&'..'!==$name){erase_standard_fixture($path.'/'.$name);}}rmdir($path);
}
function standard_assert(bool $value, string $message): void { if(!$value){throw new RuntimeException($message);} }
$id=bin2hex(random_bytes(6));$fixture=sys_get_temp_dir().'/10t-standard-'.$id;mkdir($fixture);
register_shutdown_function(static function()use($fixture){erase_standard_fixture($fixture);});
foreach(array('/core','/content','/content/plugins','/content/languages','/temp') as $dir){mkdir($fixture.$dir);}
foreach(array('wp-admin','wp-includes','wp-settings.php','index.php') as $entry){symlink($wordpress_root.'/'.$entry,$fixture.'/core/'.$entry);}
file_put_contents($fixture.'/core/wp-config.php','<?php require '.var_export($wordpress_root.'/wp-config.php',true).';');
define('ABSPATH',$fixture.'/core/');define('WP_ADMIN',true);define('WP_CONTENT_DIR',$fixture.'/content');define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');define('WP_LANG_DIR',WP_CONTENT_DIR.'/languages');define('WP_TEMP_DIR',$fixture.'/temp');define('FS_METHOD','direct');define('DISABLE_WP_CRON',true);
require $wordpress_root.'/wp-load.php';standard_assert(!is_multisite(),'Single-site fixture only; no Multisite proof.');wp_using_ext_object_cache(true);wp_installing(false);
set_error_handler(static function($severity,$message,$file,$line){if(!(error_reporting()&$severity)){return false;}throw new ErrorException($message,0,$severity,$file,$line);});
require_once ABSPATH.'wp-admin/includes/admin.php';require_once ABSPATH.'wp-admin/includes/plugin-install.php';require_once ABSPATH.'wp-admin/includes/update.php';
$source_root=dirname(__DIR__,2);require_once $source_root.'/includes/class-plugin.php';(new TenT\GitHubUpdater\Plugin())->register_hooks();
$admins=get_users(array('role'=>'administrator','number'=>1));standard_assert((bool)$admins,'Fixture administrator required.');wp_set_current_user($admins[0]->ID);
$slug='managed-'.$id;$managed=$slug.'/main.php';$other='other-'.$id.'/main.php';$repository='https://github.com/owner/managed-fixture';
$body="<?php\n/*\nPlugin Name: Managed lifecycle fixture\nVersion: 1.0\nUpdate URI: $repository\n*/\n\$GLOBALS['standard_fixture_executed']=(\$GLOBALS['standard_fixture_executed']??0)+1;\n";
mkdir(WP_PLUGIN_DIR.'/'.$slug);file_put_contents(WP_PLUGIN_DIR.'/'.$managed,$body);mkdir(dirname(WP_PLUGIN_DIR.'/'.$other));file_put_contents(WP_PLUGIN_DIR.'/'.$other,"<?php\n/*\nPlugin Name: Unrelated provider fixture\nVersion: 1.0\nUpdate URI: https://example.test/provider\n*/\n");
$managed_hash=hash_file('sha256',WP_PLUGIN_DIR.'/'.$managed);$other_hash=hash_file('sha256',WP_PLUGIN_DIR.'/'.$other);
$names=array('active_plugins','auto_update_plugins','wordpress_github_updater_registry','recently_activated','uninstall_plugins');$actual=array();foreach($names as $name){$actual[$name]=get_option($name);}
$initial=array('recently_activated'=>array(),'uninstall_plugins'=>array(),'active_plugins'=>array($other),'auto_update_plugins'=>array($other),'wordpress_github_updater_registry'=>array('schema_version'=>1,'registrations'=>array()));
$owned=array();$filters=array();$fixture_keys=array();
$http_requests=array();
try {
 foreach($initial as $name=>$value){
  $key='10t_standard_'.$id.'_'.$name;standard_assert(add_option($key,$value,'',false),'Existing fixture option preserved.');$owned[]=$key;$fixture_keys[$name]=$key;
  $read=static fn()=>get_option($key);$write=static function($new,$old)use($key){update_option($key,$new,false);return $old;};
  add_filter('pre_option_'.$name,$read);add_filter('pre_update_option_'.$name,$write,10,2);$filters[]=array($name,$read,$write);
 }
 $guard=static function($value,$name,$old)use(&$owned){if(!in_array($name,$owned,true)&&$value!==$old){throw new RuntimeException('Unexpected persistent option mutation: '.$name);}return $value;};add_filter('pre_update_option',$guard,PHP_INT_MAX,3);
 $api='https://api.github.com/repos/owner/managed-fixture';
 $release=array('id'=>1,'tag_name'=>'v1.1','draft'=>false,'prerelease'=>false,'published_at'=>'2026-11-28T12:00:00Z','assets'=>array(array('id'=>10,'name'=>$slug.'.zip','state'=>'uploaded','size'=>100,'url'=>$api.'/releases/assets/10','browser_download_url'=>$repository.'/releases/download/v1.1/'.$slug.'.zip')));
 $http=static function($pre,$args,$url)use(&$http_requests,$api,$release){
  $http_requests[]=$url;standard_assert(empty($args['stream']),'Lifecycle check must never download a package.');
  if(str_contains($url,'api.wordpress.org/plugins/update-check/')){$data=array('plugins'=>array(),'no_update'=>array(),'translations'=>array());}
  elseif($url===$api){$data=array('full_name'=>'owner/managed-fixture','private'=>false);}
  elseif(str_starts_with($url,$api.'/releases?')){parse_str(parse_url($url,PHP_URL_QUERY),$query);$data='1'===$query['page']?array($release):array();}
  else{throw new RuntimeException('Unexpected HTTP endpoint: '.$url);}
  return array('response'=>array('code'=>200),'headers'=>array('content-type'=>'application/json'),'body'=>json_encode($data));
 };add_filter('pre_http_request',$http,10,3);
 $other_provider=static fn($incoming,$headers,$file)=>$file===$other?array('slug'=>dirname($other),'version'=>'1.5','url'=>'https://example.test/provider','package'=>'https://example.test/other.zip'):$incoming;
 add_filter('update_plugins_example.test',$other_provider,10,3);
 $management_page=new TenT\GitHubUpdater\Admin\Registry_Page();
 $registry_post=static fn($purpose,$extra=array())=>array_merge(array('plugin_basename'=>$managed,'_wpnonce'=>wp_create_nonce(TenT\GitHubUpdater\Admin_Nonce::action('10t_gu_'.$purpose.('register'===$purpose?'':'_'.$managed)))),$extra);
 $preferences=static fn()=>array(get_option('active_plugins'),get_site_option('auto_update_plugins'));
 $before_preferences=$preferences();wp_cache_set('update_plugins',(object)array('old'=>true),'site-transient');
 standard_assert($management_page->process_request('register',$registry_post('register',array('repository_url'=>$repository)),'POST') instanceof TenT\GitHubUpdater\Registry\Registration,'Native registration failed.');
 standard_assert($preferences()===$before_preferences&&false===get_site_transient('update_plugins'),'Register changed choices or retained old update cache.');
 standard_assert(empty($GLOBALS['standard_fixture_executed']),'Registration executed plugin code.');
 // Core activation executes only the fixture PHP and persists into a separate real option.
 $activated=activate_plugin($managed);standard_assert(!is_wp_error($activated)&&is_plugin_active($managed)&&1===($GLOBALS['standard_fixture_executed']??0),'Native activation failed.');
 standard_assert(get_site_option('auto_update_plugins')===array($other),'Activation changed automatic-update choice.');
 $auto=array_unique(array_merge((array)get_site_option('auto_update_plugins'),array($managed)));update_site_option('auto_update_plugins',$auto);
 wp_cache_delete($fixture_keys['auto_update_plugins'],'options');standard_assert(get_site_option('auto_update_plugins')===$auto,'Auto-update preference did not persist in fixture option.');
 wp_update_plugins(array('fixture_force'=>true));
 $native=get_site_transient('update_plugins');standard_assert(($native->response[$managed]->new_version??null)==='1.1'&&($native->response[$other]->package??null)==='https://example.test/other.zip','Native providers did not compose.');
 $before_preferences=$preferences();standard_assert(true===$management_page->process_request('check',$registry_post('check'),'POST'),'Native Check now failed.');
 standard_assert($preferences()===$before_preferences&&false===get_site_transient('update_plugins'),'Manual check changed choices or failed to invalidate cache.');
 // A subsequent core check rebuilds both providers, using warm managed metadata.
 $before_http=count($http_requests);wp_update_plugins(array('fixture_force'=>true));$native=get_site_transient('update_plugins');
 standard_assert(($native->response[$managed]->new_version??null)==='1.1'&&($native->response[$other]->new_version??null)==='1.5','Core did not rebuild both providers after invalidation.');
 standard_assert(count($http_requests)===$before_http+1,'Core rebuild should reuse managed metadata and request only WordPress.org.');
 standard_assert(!isset($native->response[$managed]->autoupdate)&&$preferences()===$before_preferences,'Metadata forced an automatic-update or activation choice.');
 $_SERVER['HTTP_HOST']=wp_parse_url(home_url(),PHP_URL_HOST);$_SERVER['REQUEST_URI']='/wp-admin/plugins.php';
 set_current_screen('plugins');WP_Plugin_Dependencies::initialize();wp_plugin_update_rows();
 $table=_get_list_table('WP_Plugins_List_Table');$table->prepare_items();
 ob_start();try{$table->display();$html=ob_get_contents();}finally{ob_end_clean();}
 standard_assert(str_contains($html,'action=deactivate')&&str_contains($html,'update.php?action=upgrade-plugin')&&str_contains($html,'plugin-install.php?tab=plugin-information'),'Native action/update/details links missing.');
 if(wp_is_auto_update_enabled_for_type('plugin')){standard_assert(str_contains($html,'disable-auto-update')&&str_contains($html,'Disable auto-updates'),'Native auto-update control missing for enabled preference.');}
 $details=plugins_api('plugin_information',(object)array('slug'=>$slug));standard_assert(!is_wp_error($details)&&$details->version==='1.1'&&$details->download_link==='','Managed details missing or became a new-install offer.');
 $prior=(object)array('provider'=>'unchanged');standard_assert(apply_filters('plugins_api',$prior,'plugin_information',(object)array('slug'=>dirname($other)))===$prior,'Unrelated details were intercepted.');
 $before_preferences=$preferences();$hash=hash_file('sha256',WP_PLUGIN_DIR.'/'.$managed);
 standard_assert(true===$management_page->process_request('remove',$registry_post('remove'),'POST'),'Removal failed.');
 standard_assert($preferences()===$before_preferences&&hash_file('sha256',WP_PLUGIN_DIR.'/'.$managed)===$hash&&false===get_site_transient('update_plugins'),'Removal changed code/choices or retained a stale offer.');
 $before_http=count($http_requests);wp_update_plugins(array('fixture_force'=>true));$native=get_site_transient('update_plugins');
 standard_assert(!isset($native->response[$managed])&&($native->response[$other]->new_version??null)==='1.5'&&count($http_requests)===$before_http+1,'Deregistered plugin still offered or other provider changed.');
 // Re-register while active: no automatic deactivation or preference reset.
 standard_assert($management_page->process_request('register',$registry_post('register',array('repository_url'=>$repository)),'POST') instanceof TenT\GitHubUpdater\Registry\Registration,'Re-registration failed.');
 standard_assert($preferences()===$before_preferences,'Re-registration reset native choices.');
 deactivate_plugins($managed);standard_assert(!is_plugin_active($managed)&&is_plugin_active($other)&&get_site_option('auto_update_plugins')===$auto,'Native deactivation or preference preservation failed.');
 $before_preferences=$preferences();$deleted=delete_plugins(array($managed));standard_assert(true===$deleted&&!file_exists(WP_PLUGIN_DIR.'/'.$slug),'Native deletion failed.');wp_clean_plugins_cache(false);
 standard_assert((new TenT\GitHubUpdater\Registry\Registry())->get($managed) instanceof TenT\GitHubUpdater\Registry\Registration,'Native deletion silently removed registration.');
 ob_start();try{$management_page->render();$orphan_html=ob_get_contents();}finally{ob_end_clean();}
 standard_assert(str_contains($orphan_html,'Not installed — registration retained'),'Deleted plugin not shown as orphan.');
 standard_assert(true===$management_page->process_request('remove',$registry_post('remove'),'POST')&&$preferences()===$before_preferences,'Orphan removal changed native choices.');
 standard_assert(hash_file('sha256',WP_PLUGIN_DIR.'/'.$other)===$other_hash&&$managed_hash===$hash,'Unrelated/registered source changed unexpectedly.');
 foreach($fixture_keys as $name=>$key){wp_cache_delete($key,'options');standard_assert(get_option($key)===get_option($name),'Fixture option cold-cache persistence mismatch.');}
 echo "PASS: native single-site register/activate/auto-choice/check/core rebuild/details/native controls/remove/re-register/deactivate/delete/orphan removal, unrelated provider preserved; real fixture-option readback, mocked HTTP and isolated source.\n";
} finally {
 if(isset($guard)){remove_filter('pre_update_option',$guard,PHP_INT_MAX);}
 foreach($filters as [$name,$read,$write]){remove_filter('pre_option_'.$name,$read);remove_filter('pre_update_option_'.$name,$write,10);}
 foreach($owned as $key){delete_option($key);}
 foreach($actual as $name=>$value){standard_assert(get_option($name)===$value,'Actual production option changed: '.$name);}
 erase_standard_fixture($fixture);
}
