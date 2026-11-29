<?php
/**
 * Opt-in native confirmed new-install integration on a disposable single-site fixture.
 *
 * Usage: php tests/integration/native-install.php /absolute/wordpress/root all
 * Uses that installation's database connection for real advisory locks/read-only
 * preference snapshots. Standard wp-config.php required. Never run on production.
 * Plugin/content/maintenance files are confined to a temporary shadow core;
 * HTTP, option preferences and cache contents are process-local test fixtures.
 *
 * @package TenTGitHubUpdater
 */
$wordpress_root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
$modes = array( 'cache-clear-failure', 'duplicate-installed', 'duplicate-empty', 'duplicate-case', 'duplicate-registered', 'malformed-preview', 'malformed-confirm', 'admin', 'success', 'post-failure', 'tamper', 'registration-failure', 'uncertain-registration', 'foreign-target', 'ownership-loss', 'post-tamper', 'replaced-target', 'bad-options', 'wrong-token', 'replay', 'partial-copy', 'fresh-filesystem', 'http-exception' );
$scenario = $argv[2] ?? '';
if ( false === $wordpress_root || ! is_file( $wordpress_root . '/wp-config.php' ) || ! is_file( $wordpress_root . '/wp-load.php' ) || ! in_array( $scenario, array_merge( $modes, array( 'all' ) ), true ) ) {
	fwrite( STDERR, "Usage: php tests/integration/native-install.php /absolute/wordpress/root all|scenario\n" );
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
define('WP_ADMIN',true);define('WP_DISABLE_FATAL_ERROR_HANDLER',true);define('WP_CONTENT_DIR',$fixture.'/content');define('WP_PLUGIN_DIR',WP_CONTENT_DIR.'/plugins');define('WP_TEMP_DIR',$fixture.'/temp');define('FS_METHOD','direct');define('DISABLE_WP_CRON',true);
$old="<?php\n/*\nPlugin Name: Native session fixture\nVersion: 1.0\nUpdate URI: https://github.com/owner/native-session-fixture\n*/\n";
$new=str_replace('Version: 1.0','Version: 1.2',$old);file_put_contents(WP_PLUGIN_DIR.'/fixture/main.php',$old);
unlink(WP_PLUGIN_DIR.'/fixture/main.php');rmdir(WP_PLUGIN_DIR.'/fixture');
require $wordpress_root.'/wp-load.php';$mode=$scenario;$active=in_array($mode,array('active-success','active-fatal','loopback-error','install-failure'),true);$opted=$mode!=='optout';$package_requests=0;$loopbacks=0;if(is_multisite()){throw new RuntimeException('This fixture requires single-site WordPress; no Multisite coverage is claimed.');}wp_installing(false);wp_using_ext_object_cache(true);
require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/update.php';WP_Filesystem();
$root=dirname(__DIR__,2).'/';
foreach(array('github/class-repository.php','registry/class-registration.php','registry/class-option-storage.php','registry/class-installed-plugins.php','registry/class-update-uri.php','registry/class-registry-lock.php','registry/class-registry.php','github/class-api-client.php','github/class-stable-releases.php','github/class-cached-releases.php','github/class-release-tag.php','github/class-version-comparison.php','github/class-release-asset.php','github/class-release-candidate.php','github/class-release-selector.php','github/class-check-state.php','github/class-release-check.php','packages/class-archive-manifest.php','packages/class-zip-inspector.php','packages/class-zip-contents.php','packages/class-plugin-headers.php','packages/class-packaged-plugin.php','packages/class-staged-files.php','packages/class-replacement-check.php','packages/class-asset-downloader.php','updates/class-upgrade-lock.php','updates/class-validated-handoff.php','updates/class-native-session.php','updates/class-upgrade-guard.php','updates/class-request-handoff.php','updates/class-native-router.php','updates/class-update-metadata.php','installation/class-release-discovery.php','installation/class-package-discovery.php','installation/class-destination-check.php','installation/class-review-record.php','installation/class-review-storage.php','installation/class-review-result.php','installation/class-review-service.php','installation/class-install-session.php')as$f){require_once $root.'includes/'.$f;}
require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
require_once $root.'includes/admin/class-install-page.php';
$actual=array(get_option('active_plugins'),get_option('auto_update_plugins'),get_option('wordpress_github_updater_registry'));
$record=new TenT\GitHubUpdater\Registry\Registration('fixture/main.php','owner','native-session-fixture');
$fixture_registry=array('schema_version'=>1,'registrations'=>array());$fixture_registry_option='10t_gu_install_fixture_'.bin2hex(random_bytes(8));$registry_filter=fn()=>get_option($GLOBALS['fixture_registry_option'],$GLOBALS['fixture_registry']);add_filter('pre_option_wordpress_github_updater_registry',$registry_filter);
$active_filter=fn()=>($active?array('fixture/main.php'):array());add_filter('pre_option_active_plugins',$active_filter);$auto_filter=fn()=>array();add_filter('pre_option_auto_update_plugins',$auto_filter);
// Standard ZIP bytes with real deflated PHP; only fixture path is ever replaced.
$payload=gzdeflate($new);$name='fixture/main.php';$crc=crc32($new);
$local=pack('VvvvvvVVVvv',0x04034b50,20,0,8,0,0,$crc,strlen($payload),strlen($new),strlen($name),0).$name.$payload;
$central=pack('VvvvvvvVVVvvvvvVV',0x02014b50,788,20,0,8,0,0,$crc,strlen($payload),strlen($new),strlen($name),0,0,0,0,0100644<<16,0).$name;
$bytes=$local.$central.pack('VvvvvVVv',0x06054b50,0,0,1,1,strlen($central),strlen($local),0);
$api='https://api.github.com/repos/owner/native-session-fixture';$release=array('id'=>1,'tag_name'=>'v1.2','draft'=>false,'prerelease'=>false,'published_at'=>'2026-11-28T12:00:00Z','assets'=>array(array('id'=>10,'name'=>'fixture.zip','state'=>'uploaded','size'=>strlen($bytes),'url'=>$api.'/releases/assets/10','browser_download_url'=>$record->repository_url.'/releases/download/v1.2/fixture.zip')));
add_filter('pre_http_request',function($pre,$args,$url)use(&$bytes,$api,$release,$mode,&$package_requests,&$loopbacks){
 parse_str(parse_url($url,PHP_URL_QUERY)??'', $scrape);
 if(isset($scrape['wp_scrape_key'])){
  ++$loopbacks;assert_auto_ownership();
  if(!file_exists(ABSPATH.'.maintenance')||!file_exists(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/fixture/main.php')){throw new RuntimeException('Health check lost maintenance/backup');}
  if($mode==='loopback-error'){return new WP_Error('fixture_loopback','Injected loopback transport failure');}
  $key=$scrape['wp_scrape_key'];$data=$mode==='active-fatal'?array('type'=>E_ERROR,'message'=>'Injected fatal response'):true;
  return array('response'=>array('code'=>200),'headers'=>array(),'body'=>"###### wp_scraping_result_start:$key ######".json_encode($data)."###### wp_scraping_result_end:$key ######");
 }
 if(str_contains($url,'api.wordpress.org/plugins/update-check/')){return array('response'=>array('code'=>200),'headers'=>array(),'body'=>json_encode(array('plugins'=>array('other/main.php'=>array('slug'=>'other','plugin'=>'other/main.php','new_version'=>'2.0','package'=>'https://example.org/other.zip')),'translations'=>array(),'no_update'=>array())));}
 if($url===$api.'/releases/assets/10'&&!empty($args['stream'])){++$package_requests;file_put_contents($args['filename'],$bytes);return array('response'=>array('code'=>200),'headers'=>array(),'body'=>'');}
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
$admins=get_users(array('role'=>'administrator','number'=>1));if(!$admins){throw new RuntimeException('Admin fixture identity required');}wp_set_current_user($admins[0]->ID);
$_COOKIE[LOGGED_IN_COOKIE]=$admins[0]->user_login.'|'.(time()+3600).'|native-install-fixture-session|unused-signature';
$review_key='10t_gu_review_v1_site_'.get_current_blog_id().'_user_'.$admins[0]->ID;
$missing=new stdClass();if(get_option($review_key,$missing)!==$missing){throw new RuntimeException('Existing review preserved; fixture aborted');}
$registry_write_attempts=0;
$registry_writer=function($value,$previous)use($mode,&$registry_write_attempts){
 ++$registry_write_attempts;
 if($mode==='uncertain-registration'){$GLOBALS['fixture_registry']=array('schema_version'=>99);}
 elseif($mode!=='registration-failure'){$GLOBALS['fixture_registry']=$value;}
 if($mode!=='registration-failure'){update_option($GLOBALS['fixture_registry_option'],$GLOBALS['fixture_registry'],false);}
 return $previous; // Exact unchanged value prevents writes to the actual registry option.
};add_filter('pre_update_option_wordpress_github_updater_registry',$registry_writer,10,2);
function erase_route_fixture($path){if(is_link($path)||!is_dir($path)){if(file_exists($path)||is_link($path)){unlink($path);}return;}foreach(scandir($path)as$name){if($name!=='.'&&$name!=='..'){erase_route_fixture($path.'/'.$name);}}rmdir($path);}
// Actual payload mismatch while local/central CRC declarations still agree; size/metadata unchanged.
function corrupt_route_crc(string $bytes): string {
 $crc=unpack('Vvalue',substr($bytes,14,4))['value']^1;
 $central=strpos($bytes,pack('V',0x02014b50));
 if(false===$central){throw new RuntimeException('Missing fixture central record');}
 $bytes=substr_replace($bytes,pack('V',$crc),14,4);
 return substr_replace($bytes,pack('V',$crc),$central+16,4);
}
$extractions=0;
add_filter('pre_unzip_file',function($value)use(&$extractions){++$extractions;return $value;});
$fixture_registry_created=false;
try{
 $fixture_registry_created=add_option($fixture_registry_option,$fixture_registry,'',false);if(!$fixture_registry_created){throw new RuntimeException('Fixture registry option collision');}
 $early_modes=array('duplicate-installed','duplicate-empty','duplicate-case','duplicate-registered','malformed-preview');
 if($mode==='duplicate-installed'){mkdir(WP_PLUGIN_DIR.'/fixture');file_put_contents(WP_PLUGIN_DIR.'/fixture/main.php',$old);}
 if($mode==='duplicate-empty'){mkdir(WP_PLUGIN_DIR.'/fixture');}
 if($mode==='duplicate-case'){mkdir(WP_PLUGIN_DIR.'/FiXtUrE');file_put_contents(WP_PLUGIN_DIR.'/FiXtUrE/foreign','preserve');}
 if($mode==='duplicate-registered'){$fixture_registry['registrations'][$record->plugin_basename]=$record->to_array();update_option($fixture_registry_option,$fixture_registry,false);}
 if($mode==='malformed-preview'){$bytes=corrupt_route_crc($bytes);}
 $before_registry=get_option($fixture_registry_option);
 $review_service=new TenT\GitHubUpdater\Installation\Review_Service();
 $page=new TenT\GitHubUpdater\Admin\Install_Page();
 $preview_post=array('_wpnonce'=>wp_create_nonce(TenT\GitHubUpdater\Installation\Review_Service::preview_action()),'repository_url'=>$record->repository_url);
 if($mode==='admin'){
  $wp_filesystem=null; // A fresh inspection request has no initialized filesystem singleton.
  $_SERVER['REQUEST_METHOD']='POST';$_POST=$preview_post;$page->inspect_request();
  $preview=(new ReflectionProperty($page,'preview'))->getValue($page);
 }else{$preview=in_array($mode,$early_modes,true)?$page->process_request('inspect',$preview_post,'POST'):$review_service->preview($record->repository_url,$preview_post['_wpnonce']);}
 if(in_array($mode,$early_modes,true)){
  $codes=array('duplicate-installed'=>'github_updater_install_destination_installed','duplicate-empty'=>'github_updater_install_destination_exists','duplicate-case'=>'github_updater_install_destination_exists','duplicate-registered'=>'github_updater_plugin_already_registered','malformed-preview'=>'github_updater_zip_content_crc');
  if(!is_wp_error($preview)||$preview->get_error_code()!==$codes[$mode]){throw new RuntimeException('Wrong early rejection: '.(is_wp_error($preview)?$preview->get_error_code():'success'));}
  wp_cache_delete($fixture_registry_option,'options');wp_cache_delete('alloptions','options');
  if(get_option($fixture_registry_option)!==$before_registry||$registry_write_attempts!==0||$extractions!==0||get_option($review_key,false)!==false){throw new RuntimeException('Rejected preview extracted, registered or issued review');}
  if($mode==='duplicate-installed'&&file_get_contents(WP_PLUGIN_DIR.'/fixture/main.php')!==$old){throw new RuntimeException('Existing plugin overwritten');}
  if($mode==='duplicate-empty'&&scandir(WP_PLUGIN_DIR.'/fixture')!==array('.','..')){throw new RuntimeException('Foreign empty directory populated');}
  if($mode==='duplicate-case'&&file_get_contents(WP_PLUGIN_DIR.'/FiXtUrE/foreign')!=='preserve'){throw new RuntimeException('Case alias modified');}
  if(in_array($mode,array('duplicate-case','duplicate-registered','malformed-preview'),true)&&file_exists(WP_PLUGIN_DIR.'/fixture')){throw new RuntimeException('Rejected preview created destination');}
  if(get_option('active_plugins')!==array()||get_option('auto_update_plugins')!==array()||glob(WP_TEMP_DIR.'/*')){throw new RuntimeException('Rejected preview changed preferences or leaked files');}
  echo 'PASS: native negative preview '.$mode.', exact rejection, no extraction/review/registration, existing state preserved and no ZIP leak (isolated tree, mocked HTTP).' . "\n";
  return; // finally still removes only owned fixture options/tree and verifies actual preferences.
 }
 if(is_wp_error($preview)){throw new RuntimeException('Preview: '.$preview->get_error_code());}
 if($mode==='admin'){
  require_once ABSPATH.'wp-admin/includes/template.php';
  ob_start();$page->render();$review_html=ob_get_clean();
  $_SERVER['REQUEST_METHOD']='GET';
  if(!str_contains($review_html,'name="review_token" value="'.$preview->review->token.'"')||!str_contains($review_html,'fixture/main.php')||!str_contains($review_html,'fixture.zip')||str_contains($review_html,'?review_token=')){throw new RuntimeException('Native review render identity/token failure');}
 }
 if($mode==='malformed-confirm'){$bytes=corrupt_route_crc($bytes);}
 if($mode==='cache-clear-failure'){$registry_cache_filter=fn()=>(object)array('retained_offer'=>true);add_filter('pre_site_transient_update_plugins',$registry_cache_filter);}
 if($mode==='http-exception'){add_filter('pre_http_request',function(){throw new RuntimeException('Injected HTTP callback exception');},1);}
 if($mode==='fresh-filesystem'){$wp_filesystem=null;}
 if($mode==='bad-options'){add_filter('upgrader_package_options',function($options){$options['clear_destination']=true;return $options;});}
 if($mode==='wrong-token'){add_filter('upgrader_package_options',function($options){$options['hook_extra']['_10t_install']='invalid';return $options;});}
 if($mode==='post-tamper'){add_filter('upgrader_post_install',function($value){file_put_contents(WP_PLUGIN_DIR.'/fixture/main.php','changed foreign bytes');return $value;},99);}
 if($mode==='replaced-target'){add_filter('upgrader_post_install',function($value){rename(WP_PLUGIN_DIR.'/fixture',WP_PLUGIN_DIR.'/fixture-owned');mkdir(WP_PLUGIN_DIR.'/fixture');file_put_contents(WP_PLUGIN_DIR.'/fixture/foreign','preserve');return $value;},99);}
 if($mode==='partial-copy'){
  class Partial_Copy_Fixture extends WP_Filesystem_Direct { public function copy($source,$destination,$overwrite=false,$mode=false){file_put_contents($destination,'partial');return false;} }
  add_filter('upgrader_pre_install',function($value){$GLOBALS['wp_filesystem']=new Partial_Copy_Fixture(null);return $value;},99);
 }
 if($mode==='post-failure'){add_filter('upgrader_post_install',fn()=>new WP_Error('fixture_post_failure','Injected post-install failure'),99);}
 if($mode==='tamper'){add_filter('upgrader_source_selection',function($source,$working){file_put_contents(rtrim($source,'/').'/main.php','changed');return $source;},999,2);}
 if($mode==='foreign-target'){mkdir(WP_PLUGIN_DIR.'/fixture');file_put_contents(WP_PLUGIN_DIR.'/fixture/foreign','preserve');}
 if($mode==='ownership-loss'){add_filter('upgrader_post_install',function($value){global $wpdb;$name='10t-gu-upgrade:'.substr(hash('sha256',realpath(WP_PLUGIN_DIR)),0,48);$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$name));return $value;},99);}
 if($mode==='admin'){
  // Trap redirect after the actual handler finishes; no handler exit or HTTP headers needed in CLI.
  $_SERVER['REQUEST_METHOD']='POST';$_POST=array('review_token'=>$preview->review->token,'_wpnonce'=>wp_create_nonce(TenT\GitHubUpdater\Installation\Review_Service::confirmation_action($preview->review->token)),'basename'=>'foreign/main.php','package'=>'https://evil.test/untrusted.zip');
  $redirect_filter=function($url,$status){$GLOBALS['admin_redirect']=array($url,$status);throw new RuntimeException('fixture_redirect');};add_filter('wp_redirect',$redirect_filter,10,2);
  try{$page->handle_install();}catch(RuntimeException $exception){if($exception->getMessage()!=='fixture_redirect'){throw $exception;}}finally{remove_filter('wp_redirect',$redirect_filter,10);}
  if(($admin_redirect??null)!==array(admin_url('plugins.php?page='.TenT\GitHubUpdater\Admin\Install_Page::SLUG),303)){throw new RuntimeException('Native handler fixed redirect failed');}
  $_SERVER['REQUEST_METHOD']='GET';$page=new TenT\GitHubUpdater\Admin\Install_Page();
  ob_start();$page->render();$success_html=ob_get_clean();
  if(!str_contains($success_html,'notice-success')||!str_contains(html_entity_decode($success_html,ENT_QUOTES),'action=activate&plugin=fixture%2Fmain.php')||!str_contains($success_html,'_wpnonce=')){throw new RuntimeException('Native success notice/activation link missing');}
  ob_start();$page->render();$again_html=ob_get_clean();if(str_contains($again_html,'notice-success')){throw new RuntimeException('Native success notice replayed');}
  $result=(new TenT\GitHubUpdater\Registry\Registry())->get('fixture/main.php');
 }else{
 $result=(new TenT\GitHubUpdater\Installation\Install_Session())->run($preview->review->token,wp_create_nonce(TenT\GitHubUpdater\Installation\Review_Service::confirmation_action($preview->review->token)),new Automatic_Upgrader_Skin());
 }
 $target=WP_PLUGIN_DIR.'/fixture';
 wp_cache_delete($fixture_registry_option,'options');wp_cache_delete('alloptions','options');
 if(in_array($mode,array('admin','success','replay','fresh-filesystem'),true)){
  if(is_wp_error($result)||file_get_contents($target.'/main.php')!==$new||!isset($fixture_registry['registrations']['fixture/main.php'])||get_option($fixture_registry_option)!==$fixture_registry){throw new RuntimeException('Install/register failed: '.(is_wp_error($result)?$result->get_error_code():'state'));}
 }else{
  if(!is_wp_error($result)){throw new RuntimeException('Expected failure');}
  if($mode==='malformed-confirm'&&($result->get_error_code()!=='github_updater_zip_content_crc'||$package_requests!==2||$extractions!==0)){throw new RuntimeException('Changed malformed payload was not rejected by raw content gate before extraction');}
  $saved=get_option($fixture_registry_option);
  if($mode==='cache-clear-failure'){
   if($result->get_error_code()!=='github_updater_install_session_retained'||!isset($saved['registrations']['fixture/main.php'])||$registry_write_attempts!==1||file_get_contents($target.'/main.php')!==$new){throw new RuntimeException('Saved installation lost after update-cache failure');}
  }elseif($mode==='uncertain-registration'){
   if($saved!==array('schema_version'=>99)||$registry_write_attempts!==1){throw new RuntimeException('Uncertain fixture state did not remain unreadable/preserved');}
  }elseif($saved!==$before_registry||$registry_write_attempts!==($mode==='registration-failure'?1:0)){throw new RuntimeException('Failed installation unexpectedly changed registrations');}

  if(in_array($mode,array('cache-clear-failure','uncertain-registration','ownership-loss','post-tamper','partial-copy'),true)){if(!is_file($target.'/main.php')){throw new RuntimeException('Uncertain target removed');}}
  elseif(in_array($mode,array('foreign-target','replaced-target'),true)){if(file_get_contents($target.'/foreign')!=='preserve'){throw new RuntimeException('Foreign target changed');}}
  elseif(file_exists($target)){throw new RuntimeException('Owned safe failed install not cleaned: '.$result->get_error_code());}
 }
 if($mode==='replay'){
  $again=(new TenT\GitHubUpdater\Installation\Install_Session())->run($preview->review->token,wp_create_nonce(TenT\GitHubUpdater\Installation\Review_Service::confirmation_action($preview->review->token)),new Automatic_Upgrader_Skin());
  if(!is_wp_error($again)||$again->get_error_code()!=='github_updater_install_review_missing'){throw new RuntimeException('Installation replay was accepted');}
 }
 if(get_option('active_plugins')!==array()||get_option('auto_update_plugins')!==array()||glob(WP_TEMP_DIR.'/*')){throw new RuntimeException('Activation/options/temp lifecycle changed');}
 if(false!==get_option($review_key,false)){throw new RuntimeException('Consumed review survived');}
 echo 'PASS: native confirmed install '.$mode.', exact result/registration/owned cleanup or conservative retention, no activation, consumed review and no ZIP/stage leak (isolated tree, mocked HTTP).' . "\n";
}finally{
 if(isset($registry_cache_filter)){remove_filter('pre_site_transient_update_plugins',$registry_cache_filter);}
 remove_filter('pre_update_option_wordpress_github_updater_registry',$registry_writer,10);
 remove_filter('pre_option_wordpress_github_updater_registry',$registry_filter);remove_filter('pre_option_active_plugins',$active_filter);remove_filter('pre_option_auto_update_plugins',$auto_filter);remove_filter('pre_option_cron',$cron_filter);
 $pending=get_option($review_key,null);if(isset($preview)&&!is_wp_error($preview)&&is_array($pending)&&isset($pending['token_hash'])&&hash_equals($pending['token_hash'],hash('sha256',$preview->review->token))){(new TenT\GitHubUpdater\Installation\Review_Storage())->consume($preview->review->token);}
 if($fixture_registry_created){delete_option($fixture_registry_option);}
 if($actual!==array(get_option('active_plugins'),get_option('auto_update_plugins'),get_option('wordpress_github_updater_registry'))){throw new RuntimeException('Actual preferences changed');}
 erase_route_fixture($fixture);
}
