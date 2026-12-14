<?php
/**
 * Opt-in real disposable Multisite activation checks, using an existing core/DB connection.
 * Usage: php tests/integration/native-multisite-activation.php /absolute/wordpress/root --create-disposable-network [--management|--lifecycle|--zip-install|--updates|--self-updates|--http-self-updates|--scheduled-updates|--mixed-updates]
 * --zip-install and --updates are restricted to the private runtime-matrix container.
 * Creates/drops ONLY a random private table prefix; never converts the supplied install.
 * Mail/HTTP are suppressed. Requires standard single-site config and CREATE/DROP privileges.
 *
 * @package TenTGitHubUpdater
 */
function ms_fixture_assert(bool $condition,string $message): void { if(!$condition){fwrite(STDERR,$message."\n");throw new RuntimeException($message);} }
function ms_fixture_erase(string $path): void {
 if(is_link($path)||!is_dir($path)){if(file_exists($path)||is_link($path)){unlink($path);}return;}
 foreach(scandir($path)as$name){if('.'!==$name&&'..'!==$name){ms_fixture_erase($path.'/'.$name);}}rmdir($path);
}
function ms_fixture_done(string $fixture,string $phase,array $state): never {
 $state['blocked'][$phase]=array('http'=>$GLOBALS['ms_fixture_http_blocked']??0,'mail'=>$GLOBALS['ms_fixture_mail_blocked']??0);
 $state['completed'][$phase]=true;ms_fixture_save($fixture,$state);$GLOBALS['ms_worker_complete']=true;ob_end_flush();exit(0);
}
function ms_fixture_save(string $fixture,array $state): void { file_put_contents($fixture.'/state.json',json_encode($state,JSON_THROW_ON_ERROR));chmod($fixture.'/state.json',0600); }
if('--worker'!==($argv[1]??'')) {
 $core=isset($argv[1])?realpath($argv[1]):false;
 if(false===$core||!is_file($core.'/wp-config.php')||!is_file($core.'/wp-load.php')||'--create-disposable-network'!==($argv[2]??'')||(isset($argv[3])&&!in_array($argv[3],array('--management','--lifecycle','--zip-install','--updates','--self-updates','--http-self-updates','--scheduled-updates','--mixed-updates'),true))){
  fwrite(STDERR,"Usage: php tests/integration/native-multisite-activation.php /absolute/wordpress/root --create-disposable-network [--management|--lifecycle|--zip-install|--updates|--self-updates|--http-self-updates|--scheduled-updates|--mixed-updates]\n");exit(2);
 }
 if(in_array($argv[3]??'',array('--zip-install','--updates','--self-updates','--http-self-updates','--scheduled-updates','--mixed-updates'),true)){ms_fixture_assert('1'===getenv('TEN_T_RUNTIME_MATRIX')&&str_starts_with($core,'/workspace/cores/')&&is_file('/workspace/wordpress-github-updater.zip'),'ZIP installation audit requires private runtime container.');}
 $id=bin2hex(random_bytes(6));$fixture=sys_get_temp_dir().'/10t-multisite-'.$id;mkdir($fixture,0700);
 $state=array('core'=>$core,'prefix'=>'10t_ms_'.$id.'_','domain'=>'10t-'.$id.'.invalid','owns_tables'=>false,'management'=>in_array($argv[3]??'',array('--management','--lifecycle'),true),'updates'=>in_array($argv[3]??'',array('--updates','--self-updates','--http-self-updates','--scheduled-updates','--mixed-updates'),true),'self_updates'=>in_array($argv[3]??'',array('--self-updates','--http-self-updates'),true),'live_health'=>in_array($argv[3]??'',array('--http-self-updates','--scheduled-updates','--mixed-updates'),true),'scheduled'=>in_array($argv[3]??'',array('--scheduled-updates','--mixed-updates'),true),'mixed'=>('--mixed-updates'===($argv[3]??'')),'mixed_cache'=>getenv('TEN_T_MS_MIXED_CACHE')?:'off','zip_install'=>in_array($argv[3]??'',array('--zip-install','--updates','--self-updates','--http-self-updates','--scheduled-updates','--mixed-updates'),true),'lifecycle'=>('--lifecycle'===($argv[3]??'')));
 ms_fixture_save($fixture,$state);
 foreach(array('/core','/content','/content/plugins','/content/languages','/temp','/cleanup-plugins')as$dir){mkdir($fixture.$dir,0700);}
 foreach(array('wp-admin','wp-includes','index.php')as$name){symlink($core.'/'.$name,$fixture.'/core/'.$name);}
 file_put_contents($fixture.'/core/wp-config.php','<?php require '.var_export($core.'/wp-config.php',true).';');
 $wrapper="<?php\nif(defined('CUSTOM_USER_TABLE')||defined('CUSTOM_USER_META_TABLE')){throw new RuntimeException('Shared custom user tables are unsupported.');}\nif(defined('MULTISITE')&&MULTISITE&&!defined('TEN_T_MS_FIXTURE_NETWORK')){throw new RuntimeException('A standard single-site source config is required.');}\n\$GLOBALS['ten_t_original_prefix']=\$table_prefix;\n\$table_prefix=".var_export($state['prefix'],true).";\nrequire ".var_export($core.'/wp-settings.php',true).";\n";
 file_put_contents($fixture.'/core/wp-settings.php',$wrapper);
 // Copy only production PHP: no Git metadata, local planning, tests or release artifacts.
 $plugin_root=dirname(__DIR__,2);$destination=$fixture.'/content/plugins/wordpress-github-updater';mkdir($destination,0700);mkdir($destination.'/includes',0700);
 copy($plugin_root.'/wordpress-github-updater.php',$destination.'/wordpress-github-updater.php');
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($plugin_root.'/includes',FilesystemIterator::SKIP_DOTS))as$file){
  if(!$file->isFile()||'php'!==$file->getExtension()){continue;}$relative=substr($file->getPathname(),strlen($plugin_root)+1);$target=$destination.'/'.$relative;
  if(!is_dir(dirname($target))){mkdir(dirname($target),0700,true);}copy($file->getPathname(),$target);
 }
 $run=static function(string $phase)use($fixture): int { passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --worker '.escapeshellarg($phase).' '.escapeshellarg($fixture),$status);$latest=json_decode(file_get_contents($fixture.'/state.json'),true);return 0===$status&&!empty($latest['completed'][$phase])?0:1; };
 $status=0;$cleanup_status=1;
 try {
  $phases=array('install','activate','network-boot');
  if($state['management']){
   $phases=array_merge($phases,array('management-create','other-network-activate','other-network-manage','management-preview','other-network-review-denied','management-install','management-read','management-site-denied'));
   if($state['lifecycle']){$phases=array_merge($phases,array('lifecycle-site-activate','lifecycle-site-read','lifecycle-network-activate','lifecycle-network-read','other-network-lifecycle','lifecycle-network-deactivate','lifecycle-site-deactivate','lifecycle-reset'));}
   $phases=array_merge($phases,array('management-remove','other-network-remove','management-removed'));
  }
  $phases=$state['zip_install']?array('install','zip-install','activate','network-boot','zip-state','zip-second-boot','zip-deactivate','zip-inactive','zip-second-inactive'):array_merge($phases,array('site-boot','site-only-boot'));
  if($state['updates']){
   $phases=array('install','zip-install','activate','network-boot','updates-prepare');
   foreach(array('manual-site','manual-network','manual-post-failure','auto-inactive','auto-site','auto-network','auto-optout','auto-fatal','auto-loopback','auto-install-failure','bulk-success','bulk-invalid')as$case){$phases[]='updates-'.$case;$phases[]='updates-verify-'.$case;}
  }
  if($state['self_updates']){
   $phases=array('install','zip-install','activate','network-boot','updates-self-prepare');
   foreach((!empty($state['live_health'])?array('automatic','fatal'):array('manual','automatic','fatal','loopback','postinstall'))as$case){$phases[]='updates-self-baseline-'.$case;$phases[]='updates-self-run-'.$case;if(in_array($case,array('fatal','loopback','postinstall'),true)){$phases[]='updates-self-freshrollback-'.$case;$phases[]='updates-self-recovery-'.$case;}$phases[]='updates-self-fresh-'.$case;}
  }
  if($state['scheduled']){$phases=array('install','zip-install','activate','network-boot','updates-cron-prepare');foreach(array('healthy','fatal','recovery','disabled','optout','secondary')as$case){if('recovery'!==$case){$phases[]='updates-cron-baseline-'.$case;}$phases[]='updates-cron-run-'.$case;$phases[]='updates-cron-verify-'.$case;}}
  if($state['mixed']){$phases=array('install','zip-install','activate','network-boot','updates-cron-prepare','updates-mixed-prepare');foreach(array('successfirst','failurefirst','disabled','recovery')as$case){$phases[]='updates-mixed-baseline-'.$case;$phases[]='updates-mixed-run-'.$case;$phases[]='updates-mixed-verify-'.$case;}}
  foreach($phases as$phase){$status=$run($phase);if(0!==$status){break;}}
 }finally{
  if(0!==$status&&!empty($state['updates'])&&is_file($fixture.'/bootstrap-errors.log')){fwrite(STDERR,substr(file_get_contents($fixture.'/bootstrap-errors.log'),-8192));}
  $cleanup_status=$run('cleanup');
  if(0===$cleanup_status){ms_fixture_erase($fixture);}else{fwrite(STDERR,'Cleanup incomplete; private manifest retained at '.$fixture."\n");}
 }
 exit(0!==$status?$status:$cleanup_status);
}
$phase=$argv[2]??'';$fixture=$argv[3]??'';
ms_fixture_assert(in_array($phase,array('install','activate','network-boot','site-boot','site-only-boot','cleanup','zip-install','zip-state','zip-second-boot','zip-deactivate','zip-inactive','zip-second-inactive','management-create','other-network-activate','other-network-manage','management-preview','other-network-review-denied','management-install','management-read','management-site-denied','management-remove','other-network-remove','management-removed','lifecycle-site-activate','lifecycle-site-read','lifecycle-network-activate','lifecycle-network-read','other-network-lifecycle','lifecycle-network-deactivate','lifecycle-site-deactivate','lifecycle-reset'),true)||1===preg_match('/\Aupdates-[a-z-]+\z/',$phase),'Invalid fixture phase.');
ms_fixture_assert((bool)preg_match('#\A'.preg_quote(sys_get_temp_dir(), '#').'/10t-multisite-([a-f0-9]{12})\z#',$fixture,$match)&&is_dir($fixture)&&!is_link($fixture)&&realpath($fixture)===$fixture,'Invalid private fixture directory.');
$state=json_decode(file_get_contents($fixture.'/state.json'),true,512,JSON_THROW_ON_ERROR);
ms_fixture_assert($state['prefix']==='10t_ms_'.$match[1].'_'&&is_file($state['core'].'/wp-load.php'),'Invalid fixture manifest.');
ini_set('error_log',$fixture.'/bootstrap-errors.log');
$GLOBALS['ms_worker_complete']=false;ob_start();
register_shutdown_function(static function()use($fixture,$phase){
 if(isset($GLOBALS['ms_cron_finalize'])){($GLOBALS['ms_cron_finalize'])();}
 if(!$GLOBALS['ms_worker_complete']){ $output=ob_get_contents();file_put_contents($fixture.'/failure-'.$phase.'.txt',substr(strip_tags((string)$output),0,8192));while(ob_get_level()>0){ob_end_clean();}fwrite(STDERR,'Disposable network phase did not complete: '.$phase."\n");exit(1); }
});
$other_network=str_starts_with($phase,'other-network-');$network_id=$other_network?2:1;$request_domain=$other_network?$state['other_domain']:$state['domain'];
$_SERVER['REMOTE_ADDR']='127.0.0.1';$_SERVER['HTTP_HOST']=$request_domain;$_SERVER['REQUEST_URI']=((str_starts_with($phase,'updates-verify-')||str_starts_with($phase,'updates-self-fresh')||str_starts_with($phase,'updates-cron-verify-')||str_starts_with($phase,'updates-mixed-verify-')||'updates-cron-run-secondary'===$phase)||in_array($phase,array('lifecycle-site-read','lifecycle-site-deactivate','zip-second-boot','zip-second-inactive'),true))?'/second/':'/';$_SERVER['SERVER_NAME']=$request_domain;$_SERVER['REQUEST_METHOD']='GET';$_SERVER['PHP_SELF']='install'===$phase?'/wp-admin/install.php':'/wp-admin/plugins.php';$_SERVER['SCRIPT_FILENAME']=$fixture.'/core'.$_SERVER['PHP_SELF'];
define('ABSPATH',$fixture.'/core/');define('WP_CONTENT_DIR',$fixture.'/content');define('WP_PLUGIN_DIR','cleanup'===$phase?$fixture.'/cleanup-plugins':WP_CONTENT_DIR.'/plugins');define('WP_LANG_DIR',WP_CONTENT_DIR.'/languages');define('WP_TEMP_DIR',$fixture.'/temp');define('FS_METHOD','direct');define('DISABLE_WP_CRON',true);define('WP_ADMIN',!str_starts_with($phase,'updates-cron-run-')&&!str_starts_with($phase,'updates-mixed-run-'));
if(in_array($phase,array('install','cleanup'),true)){define('WP_INSTALLING',true);}else{
 define('TEN_T_MS_FIXTURE_NETWORK',true);define('MULTISITE',true);define('SUBDOMAIN_INSTALL',false);define('DOMAIN_CURRENT_SITE',$request_domain);define('PATH_CURRENT_SITE','/');define('SITE_ID_CURRENT_SITE',$network_id);define('BLOG_ID_CURRENT_SITE',$other_network?$state['other_blog']:1);
 define('WP_NETWORK_ADMIN',!(str_starts_with($phase,'updates-verify-')||str_starts_with($phase,'updates-self-fresh')||str_starts_with($phase,'updates-cron-verify-')||str_starts_with($phase,'updates-mixed-verify-')||'updates-cron-run-secondary'===$phase)&&!in_array($phase,array('site-boot','management-site-denied','lifecycle-site-activate','lifecycle-site-read','lifecycle-site-deactivate','zip-second-boot','zip-second-inactive'),true));
}
// Install guards before bootstrap; WP_Hook converts supported preinitialized hooks.
$GLOBALS['ms_fixture_http_blocked']=0;$GLOBALS['ms_fixture_mail_blocked']=0;
$GLOBALS['wp_filter']['pre_http_request'][10][]=array('function'=>static function($pre,$args,$url){if(isset($GLOBALS['ms_live_health_url'])&&$GLOBALS['ms_live_health_url']===$url){return false;}if(false!==$pre){return $pre;}++$GLOBALS['ms_fixture_http_blocked'];return new WP_Error('fixture_http_disabled','Outbound HTTP disabled.');},'accepted_args'=>3);
$GLOBALS['wp_filter']['pre_wp_mail'][10][]=array('function'=>static function(){++$GLOBALS['ms_fixture_mail_blocked'];return true;},'accepted_args'=>2);
if(str_starts_with($phase,'updates-')){
 foreach((!empty($state['scheduled'])?array():array('cron','auto_plugin_theme_update_emails'))as$name){$keep=static fn($new,$old)=>$old;$GLOBALS['wp_filter']['pre_update_option_'.$name][PHP_INT_MAX][]=array('function'=>$keep,'accepted_args'=>2);$GLOBALS['wp_filter']['pre_update_site_option_'.$name][PHP_INT_MAX][]=array('function'=>$keep,'accepted_args'=>2);}
 if('updates-prepare'!==$phase){foreach(array('active_plugins','active_sitewide_plugins','auto_update_plugins','wordpress_github_updater_registry')as$name){$deny=static function($new,$old){if(empty($GLOBALS['ms_updates_setup'])&&$new!==$old){throw new RuntimeException('Unexpected native Multisite update preference mutation.');}return $new;};foreach(array('pre_update_option_','pre_update_site_option_')as$prefix){$GLOBALS['wp_filter'][$prefix.$name][PHP_INT_MAX][]=array('function'=>$deny,'accepted_args'=>2);}}}
}
require $state['core'].'/wp-load.php';
wp_using_ext_object_cache(!empty($state['live_health'])?false:((str_starts_with($phase,'management-')||str_starts_with($phase,'lifecycle-')||$other_network)?false:true));
global $wpdb;
ms_fixture_assert($wpdb->base_prefix===$state['prefix']&&str_starts_with($wpdb->users,$state['prefix'])&&str_starts_with($wpdb->usermeta,$state['prefix']),'Database isolation mismatch.');
$tables=static fn()=>$wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($state['prefix']).'%'));
$source_snapshot=static function()use($wpdb){
 $prefix=$GLOBALS['ten_t_original_prefix'];ms_fixture_assert((bool)preg_match('/\A[A-Za-z0-9_]+\z/',$prefix),'Invalid original table prefix.');
 $rows=$wpdb->get_results("SELECT option_name, option_value, autoload FROM `{$prefix}options` WHERE option_name IN ('active_plugins','auto_update_plugins','wordpress_github_updater_registry','siteurl','home','{$prefix}user_roles') ORDER BY option_name",ARRAY_A);
 $users=$wpdb->get_var("SELECT COUNT(*) FROM `{$prefix}users`");return hash('sha256',serialize(array($prefix,$rows,$users)));
};
if('cleanup'===$phase){
 if($state['owns_tables']){
  ms_fixture_assert(!isset($state['source_hash'])||$source_snapshot()===$state['source_hash'],'Original source state changed; inspect before cleanup.');
  $owned_tables=$tables();
  foreach($owned_tables as$table){ms_fixture_assert(str_starts_with($table,$state['prefix'])&&(bool)preg_match('/\A[a-z0-9_]+\z/',$table),'Unexpected cleanup table name.');ms_fixture_assert(false!==$wpdb->query('DROP TABLE `'.$table.'`'),'Could not remove owned fixture table.');}
  ms_fixture_assert(array()===$tables(),'Owned fixture tables remain.');
  echo 'PASS: removed '.count($owned_tables)." private network tables; original installation snapshot unchanged.\n";
 }
 ms_fixture_done($fixture,$phase,$state);
}
if('install'===$phase){
 ms_fixture_assert(array()===$tables(),'Existing prefix preserved; fixture aborted.');
 $state['source_hash']=$source_snapshot();$state['owns_tables']=true;ms_fixture_save($fixture,$state);
 require_once ABSPATH.'wp-admin/includes/upgrade.php';
 $installed=wp_install('Disposable updater network','fixture-admin','fixture@example.invalid',false,'',bin2hex(random_bytes(24)));
 ms_fixture_assert(!is_wp_error($installed)&&isset($installed['user_id']),'Disposable WordPress installation failed.');
 foreach($wpdb->tables('ms_global')as$table=>$prefixed){$wpdb->$table=$prefixed;}
 install_network();$network=populate_network(1,$state['domain'],'fixture@example.invalid','Disposable updater network','/',false);
 ms_fixture_assert(!is_wp_error($network),'Disposable network population failed.');$state['admin_id']=(int)$installed['user_id'];ms_fixture_save($fixture,$state);
 echo "PASS: installed private WordPress and network tables; no source conversion, external HTTP or mail.\n";ms_fixture_done($fixture,$phase,$state);
}
ms_fixture_assert(is_multisite()&&$network_id===get_current_network_id(),'Real network bootstrap failed.');
require_once ABSPATH.'wp-admin/includes/plugin.php';
wp_set_current_user($state['admin_id']);ms_fixture_assert(is_super_admin(),'Fixture network super administrator unavailable.');
$basename='wordpress-github-updater/wordpress-github-updater.php';
if(str_starts_with($phase,'updates-mixed-')){require dirname(__DIR__).'/support/multisite-mixed.php';ms_fixture_done($fixture,$phase,$state);}
if(str_starts_with($phase,'updates-cron-')){require dirname(__DIR__).'/support/multisite-cron.php';ms_fixture_done($fixture,$phase,$state);}
if(str_starts_with($phase,'updates-self-')){require dirname(__DIR__).'/support/multisite-self-updates.php';ms_fixture_done($fixture,$phase,$state);}
if(str_starts_with($phase,'updates-')){require dirname(__DIR__).'/support/multisite-updates.php';ms_fixture_done($fixture,$phase,$state);}
if(str_starts_with($phase,'zip-')){require dirname(__DIR__).'/support/multisite-installation.php';ms_fixture_done($fixture,$phase,$state);}
if(str_starts_with($phase,'management-')||str_starts_with($phase,'lifecycle-')||$other_network){require dirname(__DIR__).'/support/multisite-management.php';ms_fixture_done($fixture,$phase,$state);}
if('activate'===$phase){
 $second=wpmu_create_blog($state['domain'],'/second/','Second fixture site',$state['admin_id'],array('public'=>0),1);
 ms_fixture_assert(!is_wp_error($second)&&$second>1,'Second private site creation failed.');$state['second_blog']=(int)$second;ms_fixture_save($fixture,$state);
 $headers=get_plugin_data(WP_PLUGIN_DIR.'/'.$basename,false,false);ms_fixture_assert(true===$headers['Network'],'Network-only plugin header missing.');
 require_once WP_PLUGIN_DIR.'/'.$basename;
 $die=static fn()=>static function($message){ms_fixture_assert(str_contains((string)$message,'requires network activation'),'Activation denial has no correction.');throw new RuntimeException('fixture_site_activation_denied');};add_filter('wp_die_handler',$die);
 $denied=false;try{do_action('activate_'.$basename,false);}catch(RuntimeException $error){if('fixture_site_activation_denied'!==$error->getMessage()){throw $error;}$denied=true;}finally{remove_filter('wp_die_handler',$die);}
 ms_fixture_assert($denied&&!is_plugin_active_for_network($basename)&&!in_array($basename,get_option('active_plugins',array()),true),'Site-only callback mutated activation.');
 $result=activate_plugin($basename,'',false);ms_fixture_assert(!is_wp_error($result)&&is_plugin_active_for_network($basename),'Core did not promote Network:true activation.');
 ms_fixture_assert(!in_array($basename,get_option('active_plugins',array()),true),'Core recorded a site-only activation.');
 deactivate_plugins($basename,true,true);$result=activate_plugin($basename,'',true);
 ms_fixture_assert(!is_wp_error($result)&&is_plugin_active_for_network($basename),'Explicit network activation failed.');
 echo "PASS: real Multisite Network:true promotion, explicit network activation and site-only activation-callback rejection.\n";ms_fixture_done($fixture,$phase,$state);
}
if('network-boot'===$phase||'site-boot'===$phase){
 ms_fixture_assert(class_exists('TenT\\GitHubUpdater\\Plugin',false)&&has_filter('update_plugins_github.com')&&has_filter('upgrader_pre_download'),'Network activation did not load native metadata/upgrade hooks.');
 ms_fixture_assert(has_action('network_admin_edit_10t_gu_register')&&has_action('network_admin_edit_10t_gu_check')&&has_action('network_admin_edit_10t_gu_install'),'Authenticated network handlers unavailable.');
 $active=get_site_option('active_sitewide_plugins');switch_to_blog($state['second_blog']);
 ms_fixture_assert(TenT\GitHubUpdater\Environment::is_network_enabled($basename)&&get_site_option('active_sitewide_plugins')===$active&&!in_array($basename,get_option('active_plugins',array()),true),'Second site did not share network activation.');restore_current_blog();
 if('site-boot'===$phase){
  ms_fixture_assert(!is_network_admin(),'Site administration context mismatch.');
  $result=(new TenT\GitHubUpdater\Admin\Registry_Page())->process_request('register',array(),'POST');ms_fixture_assert(is_wp_error($result)&&'github_updater_admin_forbidden'===$result->get_error_code(),'Site admin bypassed network management context.');
  deactivate_plugins($basename,true,true);update_option('active_plugins',array($basename));
 }
 echo 'PASS: fresh real network bootstrap in '.('network-boot'===$phase?'Network Admin':'site admin').", shared activation across two sites; site-admin management remains denied.\n";ms_fixture_done($fixture,$phase,$state);
}
if('site-only-boot'===$phase){
 ms_fixture_assert(!is_plugin_active_for_network($basename)&&!class_exists('TenT\\GitHubUpdater\\Plugin',false)&&!has_filter('update_plugins_github.com')&&!has_filter('upgrader_pre_download'),'Site-only stored activation enabled updater components.');
 ms_fixture_assert(class_exists('TenT\\GitHubUpdater\\Environment',false)&&has_action('network_admin_notices'),'Site-only bootstrap diagnostic unavailable.');
 ob_start();try{TenT\GitHubUpdater\Environment::render_notice();$notice=ob_get_contents();}finally{ob_end_clean();}
 ms_fixture_assert(str_contains($notice,'requires network activation'),'Site-only bootstrap lacks actionable notice.');
 echo "PASS: fresh real Multisite site-only stored activation stays inert with a Network Admin correction.\n";
}

ms_fixture_done($fixture,$phase,$state);
