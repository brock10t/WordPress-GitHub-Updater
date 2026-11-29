<?php
/** Built-in self ownership through metadata, native routing and complete package gates. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Updates\Native_Router;
use TenT\GitHubUpdater\Updates\Upgrade_Guard;
require __DIR__.'/support/handoff-environment.php';
require dirname(__DIR__).'/includes/updates/class-request-handoff.php';
require dirname(__DIR__).'/includes/updates/class-native-router.php';
require dirname(__DIR__).'/includes/updates/class-upgrade-guard.php';
$content=sys_get_temp_dir().'/10t-router-'.bin2hex(random_bytes(6));mkdir($content);mkdir($content.'/upgrade');define('WP_CONTENT_DIR',$content);
$hooks=array();$filter_stack=array();
function add_filter($hook,$cb,$priority=10,$accepted=1){$GLOBALS['hooks'][$hook][$priority][]=array($cb,$accepted);}
function add_action($hook,$cb,$priority=10,$accepted=1){add_filter($hook,$cb,$priority,$accepted);}
function remove_filter($hook,$cb,$priority=10){foreach($GLOBALS['hooks'][$hook][$priority]??array()as$i=>$item){if($item[0]===$cb){unset($GLOBALS['hooks'][$hook][$priority][$i]);}}}
function remove_action($hook,$cb,$priority=10){remove_filter($hook,$cb,$priority);}
function doing_filter($hook){return in_array($hook,$GLOBALS['filter_stack'],true);}
function route_filter($hook,...$args){$GLOBALS['filter_stack'][]=$hook;$priorities=array_keys($GLOBALS['hooks'][$hook]??array());sort($priorities);try{foreach($priorities as$p){foreach($GLOBALS['hooks'][$hook][$p]??array()as[$cb,$accepted]){$args[0]=$cb(...array_slice($args,0,$accepted));}}return$args[0];}finally{array_pop($GLOBALS['filter_stack']);}}
function do_action($hook,...$args){$priorities=array_keys($GLOBALS['hooks'][$hook]??array());sort($priorities);foreach($priorities as$p){foreach($GLOBALS['hooks'][$hook][$p]??array()as[$cb,$accepted]){$cb(...array_slice($args,0,$accepted));}}}
class Plugin_Upgrader { public int $deactivated=0; public function deactivate_plugin_before_upgrade($value,$extra){if(!$value instanceof WP_Error){++$this->deactivated;}return$value;} }
require dirname(__DIR__).'/includes/updates/class-update-metadata.php';
require dirname(__DIR__).'/includes/updates/class-plugin-information.php';
require dirname(__DIR__).'/includes/registry/class-managed-plugins.php';
function plugin_basename($path){return basename(dirname($path)).'/'.basename($path);}
function esc_html($value){return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
function esc_html__($value,$domain){return esc_html($value);}
function esc_url($value){return esc_html($value);}
$ordinary=$record;
$record=TenT\GitHubUpdater\Registry\Self_Registration::get();
mkdir($root.'/'.$record->plugin_slug);
file_put_contents($root.'/'.$record->plugin_basename,'<?php /* installed updater fixture */');
$plugins[$record->plugin_basename]=array('Name'=>'Updater fixture','Version'=>'1.0','UpdateURI'=>$record->repository_url,'Network'=>true);
$source="<?php\n/*\nPlugin Name: Updater fixture\nVersion: 1.2\nNetwork: true\nUpdate URI: ".$record->repository_url."\n*/\n";
$zip_body=zip_bytes(array(array('name'=>$record->plugin_basename,'body'=>$source)));
file_put_contents($zip,$zip_body);
$release['assets'][0]['name']=$record->asset_name;
$release['assets'][0]['size']=strlen($zip_body);
$release['assets'][0]['url']='https://api.github.com/repos/brock10t/wordpress-github-updater/releases/assets/10';
$release['assets'][0]['browser_download_url']=$record->repository_url.'/releases/download/v1.2/'.$record->asset_name;
$expected=TenT\GitHubUpdater\GitHub\Release_Selector::select(array($release),$record,'1.0');
$handoff_http_observer=static function($url,$args){if($url==='https://api.github.com/repos/brock10t/wordpress-github-updater'){return array('response'=>array('code'=>200),'headers'=>array('content-type'=>'application/json'),'body'=>json_encode(array('full_name'=>'brock10t/WordPress-GitHub-Updater','private'=>false)));}return null;};
// Empty ordinary storage must still resolve and protect the built-in identity.
$storage->save(array());
$managed_plugins=new TenT\GitHubUpdater\Registry\Managed_Plugins();
assert_zip($managed_plugins->get($record->plugin_basename)->to_array()===$record->to_array(),'Built-in identity exists with empty registry');
assert_zip((new Upgrade_Guard())->pre_download(false,'https://evil.example/self.zip',null,array('type'=>'plugin','action'=>'update','plugin'=>$record->plugin_basename))instanceof WP_Error,'Empty ordinary registry still denies unvalidated self download');
$metadata=new TenT\GitHubUpdater\Updates\Update_Metadata();
$offer=$metadata->update(false,$plugins[$record->plugin_basename],$record->plugin_basename,array());
assert_zip(is_array($offer)&&$offer['package']===$expected->asset->api_url,'Native metadata offers built-in updater without stored self entry');
$details=(new TenT\GitHubUpdater\Updates\Plugin_Information())->information(false,'plugin_information',(object)array('slug'=>$record->plugin_slug));
assert_zip(is_object($details)&&!$details instanceof WP_Error&&$details->version==='1.2'&&$details->download_link==='','Built-in details use guarded installed flow, not installation URL');
// Ordinary records can coexist and must survive self routing unchanged.
$storage->save(array($ordinary->plugin_basename=>$ordinary));
$before=serialize($options);
$managed=array('package'=>$expected->asset->api_url,'destination'=>WP_PLUGIN_DIR,'clear_destination'=>true,'clear_working'=>true,'hook_extra'=>array('plugin'=>$record->plugin_basename,'temp_backup'=>array('slug'=>$record->plugin_slug,'src'=>WP_PLUGIN_DIR,'dir'=>'plugins')));
try{
 foreach(array('empty','manual','bulk','tamper','early_failure')as$mode){
  reset_handoff();assert_zip(serialize($options)===$before,'Self routing never persists or changes registry records');$storage->save($mode==='empty'?array():array($ordinary->plugin_basename=>$ordinary));$before=serialize($options);$hooks=array();$router=new Native_Router();$guard=new Upgrade_Guard(router:$router);$guard->register_hooks();$router->register_hooks();$upgrader=new Plugin_Upgrader();
  $operation=$managed;if($mode!=='bulk'){$operation['hook_extra']+=array('type'=>'plugin','action'=>'update');}
  $operation=route_filter('upgrader_package_options',$operation);$extra=$operation['hook_extra'];
  assert_zip(isset($extra['_10t_route'])&&$extra['type']==='plugin','Managed single/bulk context normalized and tokenized');
  $path=route_filter('upgrader_pre_download',false,$operation['package'],$upgrader,$extra);
  assert_zip(is_string($path)&&is_file($path)&&count($wpdb->held)===2,'Original native caller receives validated copy inside retained scopes');
  assert_zip($guard->pre_download(false,$operation['package'],new Plugin_Upgrader(),$extra)instanceof WP_Error,'Another upgrader cannot borrow item');
  if($mode!=='early_failure'){
   $working=$content.'/upgrade/item';mkdir($working);mkdir($working.'/'.$record->plugin_slug);file_put_contents($working.'/'.$record->plugin_basename,$source);
   assert_zip(null===route_filter('pre_unzip_file',null,$path,$working),'Checked copy may enter native extraction');
   assert_zip(true===route_filter('unzip_file',true,$path,$working),'Actual staged bytes checked');unlink($path);
   if($mode==='tamper'){file_put_contents($working.'/'.$record->plugin_basename,'altered');}
   add_filter('upgrader_pre_install',array($upgrader,'deactivate_plugin_before_upgrade'),10,2);
   $pre=route_filter('upgrader_pre_install',true,$extra);
   if($mode==='tamper'){assert_zip($pre instanceof WP_Error,'Changed tree rejected before mutation');$result=$pre;}
   else{
    assert_zip(true===$pre&&0===$upgrader->deactivated,'Activation choices preserved without changing options');
    assert_zip($working.'/'.$record->plugin_slug.'/'===route_filter('upgrader_source_selection',$working.'/'.$record->plugin_slug.'/',$working,$upgrader,$extra),'Exact original source and upgrader validated');
    $result=array('destination'=>WP_PLUGIN_DIR.'/'.$record->plugin_slug);
   }
   $result=route_filter('upgrader_install_package_result',$result,$extra);
   assert_zip(($mode==='tamper')===($result instanceof WP_Error),'Original per-item native result retained');
   assert_zip(!file_exists($working),'Owned working tree cleaned');
  }
  if($mode==='bulk'){
   $second=route_filter('upgrader_package_options',$managed);$next=route_filter('upgrader_pre_download',false,$second['package'],$upgrader,$second['hook_extra']);
   assert_zip(is_string($next)&&is_file($next)&&count($wpdb->held)===2,'Next bulk item reuses request scopes with a fresh validated download');
   $failure=new WP_Error('fixture_failure','Injected second-item failure');assert_zip($failure===route_filter('upgrader_install_package_result',$failure,$second['hook_extra']),'Later item failure preserves its result');
  }
  $backup_checked=false;
  add_action('shutdown',function()use(&$backup_checked){assert_zip(count($GLOBALS['wpdb']->held)===2,'Core backup phase still has both scopes');$backup_checked=true;},100,0);
  do_action('shutdown');assert_zip($backup_checked&&array()===$wpdb->held,'Shutdown backups precede resource release');
  foreach($temps as$temp){assert_zip(!file_exists($temp),'ZIP/copy resources cleaned including early unpack failure');}
  $other=$managed;$other['hook_extra']['plugin']='unregistered/main.php';assert_zip($other===route_filter('upgrader_package_options',$other),'Unregistered options passed exactly');
 }
 // Working directory conflicts must not be purged on our behalf.
 reset_handoff();assert_zip(serialize($options)===$before,'Self routing never persists or changes registry records');$hooks=array();$router=new Native_Router();$guard=new Upgrade_Guard(router:$router);$guard->register_hooks();$router->register_hooks();file_put_contents($content.'/upgrade/foreign','keep');
 $operation=route_filter('upgrader_package_options',$managed);$error=$guard->pre_download(false,$operation['package'],new Plugin_Upgrader(),$operation['hook_extra']);assert_zip($error instanceof WP_Error&&file_get_contents($content.'/upgrade/foreign')==='keep','Foreign shared staging fails without deletion');unlink($content.'/upgrade/foreign');
 // Conflicts and malformed storage cannot override built-in ownership.
 foreach(array(
  $record,
  new TenT\GitHubUpdater\Registry\Registration($record->plugin_basename,'other','repo'),
  new TenT\GitHubUpdater\Registry\Registration('WORDPRESS-GITHUB-UPDATER/other.php','other','repo'),
  new TenT\GitHubUpdater\Registry\Registration('other/main.php','BROCK10T','WordPress-GitHub-Updater')
 )as$conflict){$storage->save(array($conflict->plugin_basename=>$conflict));assert_zip($managed_plugins->get($record->plugin_basename)instanceof WP_Error,'Stored self/repository/directory conflicts fail closed');}
 $options[TenT\GitHubUpdater\Registry\Option_Storage::OPTION_NAME]='malformed';
 assert_zip($managed_plugins->get($record->plugin_basename)instanceof WP_Error,'Malformed storage is not treated as empty');
 $options=array();$storage->save(array());
 $plugins[$record->plugin_slug.'/other.php']=array('Version'=>'1.0');
 assert_zip($managed_plugins->check_update_uri($record->plugin_basename)instanceof WP_Error,'Multiple installed entry points fail closed');
 unset($plugins[$record->plugin_slug.'/other.php']);
 foreach(array('','false','https://github.com/other/repo')as$uri){$plugins[$record->plugin_basename]['UpdateURI']=$uri;assert_zip($managed_plugins->check_update_uri($record->plugin_basename)instanceof WP_Error,'Fresh self header prerequisites required');}
 $plugins[$record->plugin_basename]['UpdateURI']=$record->repository_url;
 $registry=new TenT\GitHubUpdater\Registry\Registry();
 $plugins['another/main.php']=array('Version'=>'1.0','UpdateURI'=>$record->repository_url);
 assert_zip($registry->register('another/main.php',$record->repository_url)instanceof WP_Error,'Ordinary registrations cannot claim built-in repository');
 assert_zip($registry->register($record->plugin_basename,$record->repository_url)instanceof WP_Error,'Self cannot be manually registered');
 // Full handoff must reject invalid self package identity before any consumer runs.
 $bad_source=str_replace($record->repository_url,'https://github.com/other/repo',$source);
 $zip_body=zip_bytes(array(array('name'=>$record->plugin_basename,'body'=>$bad_source)));
 $release['assets'][0]['size']=strlen($zip_body);
 $bad_expected=TenT\GitHubUpdater\GitHub\Release_Selector::select(array($release),$record,'1.0');
 reset_handoff();$consumed=false;
 $denied=(new TenT\GitHubUpdater\Updates\Validated_Handoff())->run($record,$bad_expected,function()use(&$consumed){$consumed=true;});
 assert_zip($denied instanceof WP_Error&&!$consumed&&array()===$wpdb->held,'Invalid packaged self Update URI cannot enter replacement consumer and locks are released');
 echo "PASS: built-in metadata/details with empty registry, guarded self manual/bulk-shaped routing, complete ZIP/staged/preflight gates, retained lock lifetime, registry preservation and conflict rejection (native methods doubled).\n";
}finally{unlink($root.'/'.$record->plugin_basename);rmdir($root.'/'.$record->plugin_slug);unlink($zip);unlink($root.'/fixture/main.php');rmdir($root.'/fixture');rmdir($root);rmdir($content.'/upgrade');rmdir($content);}
