<?php
/** Container-only persistent existing-plugin registration release audit. */
if('1'!==getenv('TEN_T_RUNTIME_MATRIX')){exit(2);}
$core=isset($argv[1])?realpath($argv[1]):false;$phase=$argv[2]??'';
if(!$core||!str_starts_with($core,'/workspace/cores/')||!in_array($phase,array('prepare','read-remove','final'),true)){throw new RuntimeException('Invalid private registration invocation.');}
function registration_assert($ok,$message){if(!$ok){throw new RuntimeException($message);}}
function registration_error($result,$code){registration_assert(is_wp_error($result)&&$code===$result->get_error_code(),'Expected exact registration error '.$code);}
$_SERVER['HTTP_HOST']='matrix.invalid';$_SERVER['SERVER_NAME']='matrix.invalid';$_SERVER['REQUEST_URI']='/wp-admin/plugins.php';$_SERVER['PHP_SELF']='/wp-admin/plugins.php';$_SERVER['REQUEST_METHOD']='POST';
define('WP_ADMIN',true);define('WP_DISABLE_FATAL_ERROR_HANDLER',true);
$GLOBALS['registration_http']=0;
$GLOBALS['wp_filter']['pre_http_request'][10][]=array('function'=>static function(){++$GLOBALS['registration_http'];return new WP_Error('registration_offline','HTTP blocked.');},'accepted_args'=>0);
$GLOBALS['wp_filter']['pre_wp_mail'][10][]=array('function'=>static fn()=>true,'accepted_args'=>0);
require $core.'/wp-load.php';require_once ABSPATH.'wp-admin/includes/plugin.php';require_once ABSPATH.'wp-admin/includes/template.php';
wp_set_current_user(1);registration_assert(!is_multisite()&&current_user_can('update_plugins')&&class_exists('TenT\\GitHubUpdater\\Plugin',false),'Private active updater and administrator required.');
$page=new TenT\GitHubUpdater\Admin\Registry_Page();$registry=new TenT\GitHubUpdater\Registry\Registry();
$state_file='/workspace/'.basename($core).'-'.str_replace('.','',PHP_VERSION).'-registration.json';
$fields=static fn($operation,$basename,$repo='')=>array('plugin_basename'=>$basename,'repository_url'=>$repo,'_wpnonce'=>wp_create_nonce(TenT\GitHubUpdater\Admin_Nonce::action('10t_gu_'.$operation.('register'===$operation?'':'_'.$basename))));
$files=static function(){
 $result=array();foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(WP_PLUGIN_DIR,FilesystemIterator::SKIP_DOTS))as$file){registration_assert(!$file->isLink()&&$file->isFile(),'Unexpected fixture entry.');$result[substr($file->getPathname(),strlen(WP_PLUGIN_DIR)+1)]=hash_file('sha256',$file->getPathname());}ksort($result);return $result;
};
$sql_state=static function(){global $wpdb;return $wpdb->get_results("SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name IN ('wordpress_github_updater_registry','active_plugins','auto_update_plugins') ORDER BY option_name",ARRAY_A);};
$http_start=$GLOBALS['registration_http'];
if('prepare'===$phase){
 $fixtures=array('active/main.php'=>'https://github.com/owner/active','inactive/main.php'=>'https://github.com/owner/inactive','pending/main.php'=>null,'disabled/main.php'=>'false','mismatch/main.php'=>'https://github.com/owner/wrong','wronghost/main.php'=>'https://GITHUB.COM/owner/wronghost','reuse/main.php'=>'https://github.com/owner/active','shared/a.php'=>'https://github.com/owner/shared','shared/b.php'=>'https://github.com/owner/shared','orphan/main.php'=>'https://github.com/owner/orphan','standalone.php'=>'https://github.com/owner/standalone');
 foreach($fixtures as$basename=>$uri){$path=WP_PLUGIN_DIR.'/'.$basename;if(!is_dir(dirname($path))){mkdir(dirname($path),0755,true);}file_put_contents($path,"<?php\n/*\nPlugin Name: Registration fixture\nVersion: 1.0\n".(null!==$uri?'Update URI: '.$uri."\n":'')."*/\n");}wp_clean_plugins_cache(false);
 registration_assert(!is_wp_error(activate_plugin('active/main.php')),'Fixture activation failed.');update_option('auto_update_plugins',array('active/main.php'));
 $saved=array('files'=>$files(),'active'=>get_option('active_plugins'),'auto'=>get_option('auto_update_plugins'));
 $deny=static function($post,$code,$operation='register',$method='POST')use($page,$sql_state,$files){$before=$sql_state();$hashes=$files();registration_error($page->process_request($operation,$post,$method),$code);registration_assert($before===$sql_state()&&$hashes===$files(),'Rejected submission changed persisted registry/preferences/files.');};
 $base=$fields('register','active/main.php','https://github.com/owner/active');$bad=$base;$bad['_wpnonce']='invalid';$deny($bad,'github_updater_invalid_nonce');$deny($base,'github_updater_invalid_request_method','register','GET');wp_set_current_user(0);$deny($base,'github_updater_admin_forbidden');wp_set_current_user(1);
 foreach(array('active','inactive','orphan')as$name){$result=$page->process_request('register',$fields('register',$name.'/main.php','https://github.com/owner/'.$name),'POST');registration_assert($result instanceof TenT\GitHubUpdater\Registry\Registration,'Valid explicit registration failed.');}
 $deny($base,'github_updater_plugin_already_registered');
 foreach(array(array('pending/main.php','pending','missing_update_uri'),array('disabled/main.php','disabled','disabled_update_uri'),array('mismatch/main.php','mismatch','update_uri_mismatch'),array('wronghost/main.php','wronghost','update_uri_hostname_mismatch'),array('reuse/main.php','active','repository_already_registered'),array('shared/a.php','shared','plugin_directory_conflict'),array('standalone.php','standalone','unsupported_plugin_basename'),array('missing/main.php','missing','plugin_not_installed'),array('Active/main.php','active','plugin_not_installed'),array('wordpress-github-updater/wordpress-github-updater.php','self','self_registration_reserved'))as$case){$deny($fields('register',$case[0],'https://github.com/owner/'.$case[1]),'github_updater_'.$case[2]);}
 $pending=$fields('register','pending/main.php','https://github.com/owner/pending');$pending['allow_pending']='0';$deny($pending,'github_updater_invalid_admin_input');$pending['allow_pending']='1';registration_assert($page->process_request('register',$pending,'POST') instanceof TenT\GitHubUpdater\Registry\Registration,'Explicit pending registration failed.');registration_error($registry->check_update_uri('pending/main.php'),'github_updater_missing_update_uri');
 registration_assert($saved['files']===$files()&&$saved['active']===get_option('active_plugins')&&$saved['auto']===get_option('auto_update_plugins')&&!is_plugin_active('inactive/main.php'),'Registration changed source or activation/auto choices.');
 global $wpdb;$raw=$wpdb->get_row($wpdb->prepare("SELECT option_value,autoload FROM {$wpdb->options} WHERE option_name=%s",'wordpress_github_updater_registry'),ARRAY_A);$envelope=maybe_unserialize($raw['option_value']);registration_assert(1===$envelope['schema_version']&&4===count($envelope['registrations'])&&!in_array($raw['autoload'],array('yes','on','auto-on','auto'),true),'Actual SQL plain non-autoload envelope invalid.');
 $saved['registry']=$raw['option_value'];file_put_contents($state_file,json_encode($saved,JSON_THROW_ON_ERROR));
 echo "PASS: explicit active/inactive/pending registration, 15 denied submissions preserve SQL/files, native nonces/caps and non-autoload envelope.\n";
}else{
 $saved=json_decode(file_get_contents($state_file),true,512,JSON_THROW_ON_ERROR);
 registration_assert($saved['files']===$files()&&$saved['active']===get_option('active_plugins')&&$saved['auto']===get_option('auto_update_plugins'),'Cross-request source/preferences changed.');
 if('read-remove'===$phase){
  global $wpdb;$raw=$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s",'wordpress_github_updater_registry'));registration_assert($saved['registry']===$raw,'Cross-request persisted envelope changed.');
  foreach(array('active','inactive','pending','orphan')as$name){$record=$registry->get($name.'/main.php');registration_assert($record instanceof TenT\GitHubUpdater\Registry\Registration,'Fresh process lost registration.');}registration_error($registry->check_update_uri('pending/main.php'),'github_updater_missing_update_uri');
  ob_start();$page->render();$html=ob_get_clean();registration_assert(str_contains($html,'pending/main.php')&&str_contains($html,'active/main.php'),'Native registry rendering lost records.');
  $before=$sql_state();$wrong=$fields('remove','active/main.php');$wrong['_wpnonce']=wp_create_nonce(TenT\GitHubUpdater\Admin_Nonce::action('10t_gu_remove_inactive/main.php'));registration_error($page->process_request('remove',$wrong,'POST'),'github_updater_invalid_nonce');registration_assert($before===$sql_state(),'Wrong-target removal changed SQL.');
  unlink(WP_PLUGIN_DIR.'/orphan/main.php');rmdir(WP_PLUGIN_DIR.'/orphan');wp_clean_plugins_cache(false);unset($saved['files']['orphan/main.php']);registration_assert(!is_wp_error($registry->get('orphan/main.php')),'Orphan registration was silently removed.');
  foreach(array('active','inactive','pending','orphan')as$name){registration_assert(true===$page->process_request('remove',$fields('remove',$name.'/main.php'),'POST'),'Explicit removal failed.');}
  registration_assert($saved['files']===$files()&&$saved['active']===get_option('active_plugins')&&$saved['auto']===get_option('auto_update_plugins'),'Deregistration changed retained files/preferences.');file_put_contents($state_file,json_encode($saved,JSON_THROW_ON_ERROR));
  echo "PASS: fresh-process discovery/rendering, pending diagnostic, scoped removal nonce, orphan retention and explicit deregistration preserve remaining files/choices.\n";
 }else{registration_assert(array()===$registry->all()&&array()===get_option('wordpress_github_updater_registry')['registrations'],'Fresh final process retained removed registrations.');unlink($state_file);echo "PASS: fresh-process empty registry with original retained files/activation/automatic choices.\n";}
}
registration_assert($http_start===$GLOBALS['registration_http'],'Registration lifecycle attempted remote HTTP.');
echo 'PASS: registration phase '.$phase.'; PHP '.PHP_VERSION.' / WordPress '.$GLOBALS['wp_version']."\n";
