<?php
/**
 * Opt-in native manual updater integration on a disposable single-site fixture.
 *
 * Usage: php tests/integration/native-manual.php /absolute/wordpress/root all
 * Uses that installation's database connection for real advisory locks/read-only
 * preference snapshots. Standard wp-config.php required. Never run on production.
 * Plugin/content/maintenance files are confined to a temporary shadow core;
 * HTTP, option preferences and cache contents are process-local test fixtures.
 *
 * @package TenTGitHubUpdater
 */
$wordpress_root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
$modes = array( 'inactive', 'active-success', 'install-failure', 'invalid-zip', 'api-timeout', 'rate-limit', 'not-found', 'registry-corrupt' );
if('1'!==getenv('TEN_T_RUNTIME_MATRIX')){fwrite(STDERR,"Container-only manual update audit.\n");exit(2);}
$scenario = $argv[2] ?? '';
if ( false === $wordpress_root || ! is_file( $wordpress_root . '/wp-config.php' ) || ! is_file( $wordpress_root . '/wp-load.php' ) || ! in_array( $scenario, array_merge( $modes, array( 'all' ) ), true ) ) {
	fwrite( STDERR, "Usage: php tests/integration/native-manual.php /absolute/wordpress/root all|scenario\n" );
	exit( 2 );
}
if ( 'all' === $scenario ) {
	foreach ( $modes as $mode ) {
		passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $wordpress_root ) . ' ' . escapeshellarg( $mode ), $status );
		if ( 0 !== $status ) {
			exit( $status );
		}
	}
	exit( 0 );
}
$fixture=sys_get_temp_dir().'/10t-native-route-'.bin2hex(random_bytes(6));mkdir($fixture);register_shutdown_function(function()use($fixture){erase_route_fixture($fixture);});mkdir($fixture.'/content');mkdir($fixture.'/content/plugins');mkdir($fixture.'/content/plugins/fixture');mkdir($fixture.'/temp');
mkdir($fixture.'/core');symlink($wordpress_root.'/wp-admin',$fixture.'/core/wp-admin');symlink($wordpress_root.'/wp-includes',$fixture.'/core/wp-includes');symlink($wordpress_root.'/index.php',$fixture.'/core/index.php');symlink($wordpress_root.'/wp-settings.php',$fixture.'/core/wp-settings.php');file_put_contents($fixture.'/core/wp-config.php',"<?php require " . var_export($wordpress_root.'/wp-config.php',true) . ";");define('ABSPATH',$fixture.'/core/');
define('WP_DISABLE_FATAL_ERROR_HANDLER',true);define('WP_CONTENT_DIR',$fixture.'/content');define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');define('WP_TEMP_DIR',$fixture.'/temp');define('FS_METHOD','direct');define('DISABLE_WP_CRON',true);
$old="<?php\n/*\nPlugin Name: Native session fixture\nVersion: 1.0\nUpdate URI: https://github.com/owner/native-session-fixture\n*/\n";
$new=str_replace('Version: 1.0','Version: 1.2',$old);file_put_contents(WP_PLUGIN_DIR.'/fixture/main.php',$old);
// Guard canonical storage before bootstrap or any later fixture read override.
foreach(array('cron','auto_plugin_theme_update_emails')as$option){$GLOBALS['wp_filter']['pre_update_option_'.$option][PHP_INT_MAX][]=array('function'=>static fn($new,$old)=>$old,'accepted_args'=>2);}
foreach(array('active_plugins','auto_update_plugins','wordpress_github_updater_registry')as$option){$GLOBALS['wp_filter']['pre_update_option_'.$option][PHP_INT_MAX][]=array('function'=>static function($new,$old){if($new!==$old){throw new RuntimeException('Unexpected preference mutation during update.');}return $old;},'accepted_args'=>2);}
require $wordpress_root.'/wp-load.php';$mode=$scenario;$active=in_array($mode,array('active-success','install-failure','invalid-zip','api-timeout','rate-limit','not-found','registry-corrupt'),true);$opted=false;$package_requests=0;$loopbacks=0;if(is_multisite()){throw new RuntimeException('This fixture requires single-site WordPress; no Multisite coverage is claimed.');}wp_installing(false);wp_using_ext_object_cache(true);
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/update.php';WP_Filesystem();
$root=dirname(__DIR__,2).'/';
foreach(array('github/class-repository.php','registry/class-registration.php','registry/class-option-storage.php','registry/class-installed-plugins.php','registry/class-update-uri.php','registry/class-registry-lock.php','registry/class-registry.php','github/class-api-client.php','github/class-stable-releases.php','github/class-cached-releases.php','github/class-release-tag.php','github/class-version-comparison.php','github/class-release-asset.php','github/class-release-candidate.php','github/class-release-selector.php','github/class-check-state.php','github/class-release-check.php','packages/class-archive-manifest.php','packages/class-zip-inspector.php','packages/class-zip-contents.php','packages/class-plugin-headers.php','packages/class-packaged-plugin.php','packages/class-staged-files.php','packages/class-replacement-check.php','packages/class-asset-downloader.php','updates/class-upgrade-lock.php','updates/class-validated-handoff.php','updates/class-native-session.php','updates/class-upgrade-guard.php','updates/class-request-handoff.php','updates/class-native-router.php','updates/class-update-metadata.php')as$f){require_once $root.'includes/'.$f;}
require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
$actual=array(get_option('active_plugins'),get_option('auto_update_plugins'),get_option('wordpress_github_updater_registry'),get_option('cron'),get_option('auto_plugin_theme_update_emails'));
$record=new TenT\GitHubUpdater\Registry\Registration('fixture/main.php','owner','native-session-fixture');
$registry_filter=fn()=>array('schema_version'=>(!empty($GLOBALS['manual_failure_enabled'])&&$mode==='registry-corrupt'?99:1),'registrations'=>array('fixture/main.php'=>$record->to_array()));add_filter('pre_option_wordpress_github_updater_registry',$registry_filter);
$active_filter=fn()=>($active?array('fixture/main.php'):array());add_filter('pre_option_active_plugins',$active_filter);$auto_filter=fn()=>($opted?array('fixture/main.php'):array());add_filter('pre_option_auto_update_plugins',$auto_filter);
// Standard ZIP bytes with real deflated PHP; only fixture path is ever replaced.
$payload=gzdeflate($new);$name='fixture/main.php';$crc=crc32($new);
$local=pack('VvvvvvVVVvv',0x04034b50,20,0,8,0,0,$crc,strlen($payload),strlen($new),strlen($name),0).$name.$payload;
$central=pack('VvvvvvvVVVvvvvvVV',0x02014b50,788,20,0,8,0,0,$crc,strlen($payload),strlen($new),strlen($name),0,0,0,0,0100644<<16,0).$name;
$bytes=$local.$central.pack('VvvvvVVv',0x06054b50,0,0,1,1,strlen($central),strlen($local),0);
$api='https://api.github.com/repos/owner/native-session-fixture';$release=array('id'=>1,'tag_name'=>'v1.2','draft'=>false,'prerelease'=>false,'published_at'=>'2026-11-28T12:00:00Z','assets'=>array(array('id'=>10,'name'=>'fixture.zip','state'=>'uploaded','size'=>strlen($bytes),'url'=>$api.'/releases/assets/10','browser_download_url'=>$record->repository_url.'/releases/download/v1.2/fixture.zip')));
add_filter('pre_http_request',function($pre,$args,$url)use($bytes,$api,$release,$mode,&$package_requests,&$loopbacks){
 parse_str(parse_url($url,PHP_URL_QUERY)??'', $scrape);
 if(isset($scrape['wp_scrape_key'])){
  ++$loopbacks;assert_auto_ownership();
  if(!file_exists(ABSPATH.'.maintenance')||!file_exists(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/fixture/main.php')){throw new RuntimeException('Health check lost maintenance/backup');}
  if($mode==='loopback-error'){return new WP_Error('fixture_loopback','Injected loopback transport failure');}
  $key=$scrape['wp_scrape_key'];$data=$mode==='active-fatal'?array('type'=>E_ERROR,'message'=>'Injected fatal response'):true;
  return array('response'=>array('code'=>200),'headers'=>array(),'body'=>"###### wp_scraping_result_start:$key ######".json_encode($data)."###### wp_scraping_result_end:$key ######");
 }
 if(str_contains($url,'api.wordpress.org/plugins/update-check/')){return array('response'=>array('code'=>200),'headers'=>array(),'body'=>json_encode(array('plugins'=>array('other/main.php'=>array('slug'=>'other','plugin'=>'other/main.php','new_version'=>'2.0','package'=>'https://example.org/other.zip')),'translations'=>array(),'no_update'=>array())));}
 if($url===$api.'/releases/assets/10'&&!empty($args['stream'])){++$package_requests;file_put_contents($args['filename'],$mode==='invalid-zip'?str_repeat('x',strlen($bytes)):$bytes);return array('response'=>array('code'=>200),'headers'=>array(),'body'=>'');}
 if($url===$api){$GLOBALS['manual_api_calls']=($GLOBALS['manual_api_calls']??0)+1;}
 if(!empty($GLOBALS['manual_failure_enabled'])&&$url===$api){
  if($mode==='api-timeout'){return new WP_Error('http_request_failed','REMOTE_SECRET timed out');}
  if(in_array($mode,array('rate-limit','not-found'),true)){return array('response'=>array('code'=>$mode==='rate-limit'?429:404),'headers'=>$mode==='rate-limit'?array('retry-after'=>'120'):array(),'body'=>'{"message":"REMOTE_SECRET"}');}
 }
 if($url===$api){$data=array('full_name'=>'owner/native-session-fixture','private'=>false);}elseif(str_starts_with($url,$api.'/releases?')){parse_str(parse_url($url,PHP_URL_QUERY),$q);$data=$q['page']==='1'?array($release):array();}else{return new WP_Error('fixture_no_network','No live HTTP permitted');}
 return array('response'=>array('code'=>200),'headers'=>array('content-type'=>'application/json'),'body'=>json_encode($data));
},10,3);
$expected=TenT\GitHubUpdater\GitHub\Release_Selector::select(array($release),$record,'1.0');$router=new TenT\GitHubUpdater\Updates\Native_Router();$guard=new TenT\GitHubUpdater\Updates\Upgrade_Guard(router:$router);$guard->register_hooks();$router->register_hooks();
$key='10t_gu_releases_v2_'.hash('sha256','site:'.get_current_blog_id().':2022-11-28:5:100:'.$record->repository_url);if(false!==get_site_transient($key)||false!==get_site_transient($key.'_cooldown')){throw new RuntimeException('Unexpected existing fixture cache');}

$metadata=new TenT\GitHubUpdater\Updates\Update_Metadata();$metadata->register_hooks();
$update_filter=fn($value)=>$value;
$cron_filter=fn()=>array('version'=>2,(time()+3600)=>array('wp_delete_temp_updater_backups'=>array(md5(serialize(array()))=>array('schedule'=>'weekly','args'=>array(),'interval'=>604800))));add_filter('pre_option_cron',$cron_filter);
$keep_emails=fn($value,$old)=>$old;add_filter('pre_update_option_auto_plugin_theme_update_emails',$keep_emails,10,2);
$injected=null;
function auto_lock_names(){global $wpdb;return array('10t-gu-upgrade:'.substr(hash('sha256',realpath(WP_PLUGIN_DIR)),0,48),'10t-gu:'.substr(hash('sha256',DB_NAME.':'.$wpdb->options.':0:wordpress_github_updater_registry'),0,56));}
function assert_auto_ownership(){global $wpdb;foreach(auto_lock_names()as$name){if('1'!==(string)$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()',$name))){throw new RuntimeException('Automatic lifecycle lost lease');}}}
function erase_route_fixture($path){if(is_link($path)||!is_dir($path)){if(file_exists($path)||is_link($path)){unlink($path);}return;}foreach(scandir($path)as$name){if($name!=='.'&&$name!=='..'){erase_route_fixture($path.'/'.$name);}}rmdir($path);}
try{
 mkdir(WP_PLUGIN_DIR.'/other');file_put_contents(WP_PLUGIN_DIR.'/other/main.php',"<?php /* Plugin Name: Unrelated fixture */");wp_clean_plugins_cache(false);
 wp_update_plugins(array('fixture_force'=>true));$native=get_site_transient('update_plugins');$offer=$native->response['fixture/main.php']??null;
 if(!$offer||$offer->new_version!=='1.2'||$offer->plugin!=='fixture/main.php'||$offer->package!==$api.'/releases/assets/10'||isset($offer->autoupdate)||($native->response['other/main.php']->package??null)!=='https://example.org/other.zip'){throw new RuntimeException('Native metadata composition failed');}
 echo "PASS: actual wp_update_plugins hostname hook composed exact offer and preserved unrelated source.\n";

 if($mode==='install-failure'){$injected=function(){return new WP_Error('fixture_post_error','Injected post-install failure');};add_filter('upgrader_post_install',$injected,99);}
 $GLOBALS['manual_failure_enabled']=true;
 $skin=new WP_Ajax_Upgrader_Skin();$upgrader=new Plugin_Upgrader($skin);$result=$upgrader->upgrade('fixture/main.php');
 if($injected){remove_filter('upgrader_post_install',$injected,99);}
 $early_errors=array('api-timeout'=>'github_updater_api_timeout','rate-limit'=>'github_updater_api_rate_limited','not-found'=>'github_updater_api_not_found','registry-corrupt'=>'github_updater_unsupported_registry_schema');
 $early=isset($early_errors[$mode]);$failure=$early||in_array($mode,array('install-failure','invalid-zip'),true);
 if($package_requests!==($early?0:1)||($failure?true===$result:true!==$result)){throw new RuntimeException('Unexpected native manual result.');}
 $codes=array_merge(is_wp_error($result)?$result->get_error_codes():array(),$skin->get_errors()->get_error_codes());
 if($early&&!in_array($early_errors[$mode],$codes,true)){throw new RuntimeException('Stale offer failure diagnostic missing: '.implode(',',$codes));}
 if($early&&str_contains($skin->get_error_messages(),'REMOTE_SECRET')){throw new RuntimeException('Remote error leaked into native skin.');}
 if($mode==='install-failure'&&!in_array('fixture_post_error',$codes,true)){throw new RuntimeException('Injected post-install failure diagnostic missing.');}
 if($mode==='invalid-zip'&&!$skin->get_errors()->has_errors()){throw new RuntimeException('Invalid ZIP missing native diagnostic.');}
 if($mode==='rate-limit'){
  $before=$GLOBALS['manual_api_calls'];set_site_transient('update_plugins',$native);$retry_skin=new WP_Ajax_Upgrader_Skin();$retry=(new Plugin_Upgrader($retry_skin))->upgrade('fixture/main.php');
  $retry_codes=array_merge(is_wp_error($retry)?$retry->get_error_codes():array(),$retry_skin->get_errors()->get_error_codes());
  if(true===$retry||!in_array('github_updater_api_rate_limited',$retry_codes,true)||$before!==$GLOBALS['manual_api_calls']||$package_requests!==0){throw new RuntimeException('Native retry bypassed server cooldown.');}
 }
 if($loopbacks!==0){throw new RuntimeException('Manual update unexpectedly invoked automatic health request.');}
 if(!$failure){assert_auto_ownership();}
 if(file_exists(ABSPATH.'.maintenance')){throw new RuntimeException('Maintenance was not disabled');}
 do_action('shutdown');
 $wanted=$failure?$old:$new;
 if($wanted!==file_get_contents(WP_PLUGIN_DIR.'/fixture/main.php')){throw new RuntimeException('Final native manual bytes wrong');}
 if(glob(WP_TEMP_DIR.'/*')||file_exists(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/fixture')||get_option('active_plugins')!==($active?array('fixture/main.php'):array())||get_option('auto_update_plugins')!==($opted?array('fixture/main.php'):array())){throw new RuntimeException('Route cleanup/preferences failed');}
 global $wpdb;$lock_names=auto_lock_names();foreach($lock_names as$name){if(null!==$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$name))){throw new RuntimeException('Leaked lease');}}
 echo 'PASS: native manual '.$mode.': active='.(int)$active.', exact final bytes, native replacement/rollback, maintenance/temp/lock cleanup and preserved choices (isolated tree, HTTP mocked).' . "\n";
}finally{
 $router->shutdown();delete_site_transient($key);delete_site_transient($key.'_cooldown');remove_filter('pre_option_wordpress_github_updater_registry',$registry_filter);remove_filter('pre_option_active_plugins',$active_filter);remove_filter('pre_option_auto_update_plugins',$auto_filter);remove_filter('pre_site_transient_update_plugins',$update_filter);remove_filter('pre_option_cron',$cron_filter);remove_filter('pre_update_option_auto_plugin_theme_update_emails',$keep_emails,10);
 if($actual!==array(get_option('active_plugins'),get_option('auto_update_plugins'),get_option('wordpress_github_updater_registry'),get_option('cron'),get_option('auto_plugin_theme_update_emails'))){throw new RuntimeException('Actual site options changed');}
 erase_route_fixture($fixture);
}
