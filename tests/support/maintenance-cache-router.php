<?php
/** Isolate core's maintenance check and its dynamic PHP file in a private listener. */
$fixture=getenv('TEN_T_MAINTENANCE_FIXTURE');$core=getenv('TEN_T_MAINTENANCE_CORE');
if('1'!==getenv('TEN_T_RUNTIME_MATRIX')||!is_string($fixture)||!preg_match('#\A/tmp/10t-maintenance-[a-f0-9]{12}\z#',$fixture)||realpath($fixture)!==$fixture||!is_string($core)||!str_starts_with($core,'/workspace/cores/')){http_response_code(403);exit;}
define('ABSPATH',$fixture.'/');define('WPINC','wp-includes');define('WP_INSTALLING',false);define('MINUTE_IN_SECONDS',60);
require_once $core.'/wp-includes/plugin.php';require_once $core.'/wp-includes/load.php';
$maintenance=wp_is_maintenance_mode();$disk=file_get_contents(ABSPATH.'.maintenance');preg_match('/\$upgrading\s*=\s*([0-9]+)/',$disk,$match);$disk_time=(int)($match[1]??0);
header('Content-Type: application/json');echo json_encode(array('maintenance'=>$maintenance,'raw_time'=>$disk_time,'runtime_time'=>$GLOBALS['upgrading']??null,'request_matches_disk'=>md5($disk_time)===($_GET['wp_scrape_key']??null)&&(string)$disk_time===($_GET['wp_scrape_nonce']??null),'runtime_matches_disk'=>($GLOBALS['upgrading']??null)===$disk_time,'opcache_active'=>function_exists('opcache_get_status')&&false!==opcache_get_status(false),'maintenance_cached'=>function_exists('opcache_is_script_cached')&&opcache_is_script_cached(ABSPATH.'.maintenance'),'revalidate_freq'=>ini_get('opcache.revalidate_freq'),'updater_loaded'=>class_exists('TenT\\GitHubUpdater\\Plugin',false)),JSON_THROW_ON_ERROR);
