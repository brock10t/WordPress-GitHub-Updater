<?php
/** Container-only HTTP bootstrap for native automatic-update scraping. */
$fixture=getenv('TEN_T_HEALTH_FIXTURE');
if('1'!==getenv('TEN_T_RUNTIME_MATRIX')||!is_string($fixture)||!preg_match('#\A/tmp/10t-multisite-[a-f0-9]{12}\z#',$fixture)||realpath($fixture)!==$fixture){http_response_code(403);exit;}
$state=json_decode(file_get_contents($fixture.'/state.json'),true,512,JSON_THROW_ON_ERROR);
if(empty($state['live_health'])||!isset($_GET['wp_scrape_key'],$_GET['wp_scrape_nonce'])||!is_scalar($_GET['wp_scrape_key'])||!is_scalar($_GET['wp_scrape_nonce'])){http_response_code(403);exit;}
ini_set('display_errors','0');ini_set('log_errors','1');ini_set('error_log',$fixture.'/http-errors.log');
define('ABSPATH',$fixture.'/core/');define('WP_CONTENT_DIR',$fixture.'/content');define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');define('WP_LANG_DIR',WP_CONTENT_DIR.'/languages');define('WP_TEMP_DIR',$fixture.'/temp');define('DISABLE_WP_CRON',true);define('FS_METHOD','direct');define('WP_ADMIN',false);
define('TEN_T_MS_FIXTURE_NETWORK',true);define('MULTISITE',true);define('SUBDOMAIN_INSTALL',false);define('DOMAIN_CURRENT_SITE',$state['domain']);define('PATH_CURRENT_SITE','/');define('SITE_ID_CURRENT_SITE',1);define('BLOG_ID_CURRENT_SITE',1);
define('TEN_T_MS_REAL_HEALTH_FAULT','1'===getenv('TEN_T_HEALTH_FATAL'));
$_SERVER['HTTP_HOST']=$state['domain'];$_SERVER['SERVER_NAME']=$state['domain'];$_SERVER['PHP_SELF']='/index.php';
$GLOBALS['wp_filter']['pre_http_request'][10][]=array('function'=>static fn()=>new WP_Error('fixture_no_outbound','Outbound HTTP blocked.'),'accepted_args'=>3);
$GLOBALS['wp_filter']['pre_wp_mail'][10][]=array('function'=>static fn()=>true,'accepted_args'=>2);
foreach(array('cron','auto_plugin_theme_update_emails','active_plugins','active_sitewide_plugins','auto_update_plugins','wordpress_github_updater_registry')as$name){foreach(array('pre_update_option_','pre_update_site_option_')as$prefix){$GLOBALS['wp_filter'][$prefix.$name][PHP_INT_MAX][]=array('function'=>static fn($new,$old)=>$old,'accepted_args'=>2);}}
register_shutdown_function(static function()use($fixture,$state){
 global $wpdb;$error=error_get_last();$root=WP_PLUGIN_DIR.'/wordpress-github-updater';$row=array('scraping'=>defined('WP_SANDBOX_SCRAPING')&&WP_SANDBOX_SCRAPING,'fatal_type'=>$error['type']??null,'fault'=>TEN_T_MS_REAL_HEALTH_FAULT,'entrypoint_loaded'=>in_array($root.'/wordpress-github-updater.php',get_included_files(),true),'updater_loaded'=>class_exists('TenT\\GitHubUpdater\\Plugin',false),'baseline_loaded'=>isset($GLOBALS['ms_self_baseline_loaded']),'other_loaded'=>$GLOBALS['ms_self_other_loaded']??false,'maintenance'=>is_file(ABSPATH.'.maintenance'),'backup'=>is_file(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/wordpress-github-updater/wordpress-github-updater.php'));
 if(isset($wpdb)&&function_exists('get_current_blog_id')){$row['blog']=get_current_blog_id();$row['version']=get_file_data($root.'/wordpress-github-updater.php',array('Version'=>'Version'))['Version'];$names=array('10t-gu-upgrade:'.substr(hash('sha256',realpath(WP_PLUGIN_DIR)),0,48),'10t-gu:'.substr(hash('sha256',DB_NAME.':'.$wpdb->sitemeta.':1:wordpress_github_updater_registry'),0,56));$row['leases']=array();foreach($names as$name){$owner=$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$name));$row['leases'][]=null!==$owner&&(string)$owner!==(string)$wpdb->get_var('SELECT CONNECTION_ID()');}}
 file_put_contents($fixture.'/http-evidence.jsonl',json_encode($row,JSON_THROW_ON_ERROR)."\n",FILE_APPEND|LOCK_EX);
});
require $state['core'].'/wp-load.php';
echo 'Private WordPress active-plugin bootstrap completed.';
