<?php
/** Native self-update failure profiles; loaded only by the opt-in fixture. */
function self_failure_cases(): array {
 return array(
  'timeout'=>array('metadata','api_timeout'),
  'not_found'=>array('metadata','api_not_found'),
  'forbidden'=>array('metadata','api_access_denied'),
  'rate_limit'=>array('metadata','api_rate_limited'),
  'unavailable'=>array('metadata','api_unavailable'),
  'invalid_json'=>array('metadata','api_invalid_response'),
  'wrong_repository'=>array('metadata','repository_identity_mismatch'),
  'private_repository'=>array('metadata','repository_not_public'),
  'later_page_timeout'=>array('metadata','api_timeout'),
  'invalid_tag'=>array('metadata','unsupported_release_tag'),
  'missing_asset'=>array('metadata','release_asset_missing'),
  'duplicate_asset'=>array('metadata','release_asset_ambiguous'),
  'foreign_asset'=>array('metadata','release_asset_url_mismatch'),
  'no_releases'=>array('empty','no_releases'),
  'prerelease_only'=>array('empty','no_releases'),
  'draft_only'=>array('empty','no_releases'),
  'forced_refresh_failure'=>array('metadata','api_timeout'),
  'download_not_found'=>array('package','download_http'),
  'download_redirect'=>array('package','download_redirect'),
  'zip_crc'=>array('package','zip_content_crc'),
  'zip_path'=>array('package','archive_path'),
  'package_version'=>array('package','package_version'),
  'package_uri'=>array('package','update_uri_mismatch'),
  'package_php'=>array('package','package_php'),
  'package_wordpress'=>array('package','package_wordpress'),
  'package_dependency'=>array('package','package_dependencies'),
 );
}
function self_failure_response( mixed $body, int $code = 200, array $headers = array() ): array {
 return array('response'=>array('code'=>$code),'headers'=>$headers + array('content-type'=>'application/json'),'body'=>is_string($body)?$body:wp_json_encode($body));
}
function self_failure_http( string $profile, string $url, string $api ): mixed {
 if ( 'later_page_timeout' === $profile && $url === $api . '/releases?per_page=100&page=2' ) { return new WP_Error('http_request_failed','REMOTE_SECRET timed out'); }
 if ( $url !== $api ) { return null; }
 switch ( $profile ) {
  case 'timeout': return new WP_Error('http_request_failed','REMOTE_SECRET timed out');
  case 'not_found': return self_failure_response(array('message'=>'REMOTE_SECRET'),404);
  case 'forbidden': return self_failure_response(array('message'=>'REMOTE_SECRET denied'),403);
  case 'rate_limit': return self_failure_response(array('message'=>'REMOTE_SECRET'),429,array('retry-after'=>'120'));
  case 'unavailable': return self_failure_response(array('message'=>'REMOTE_SECRET'),503,array('retry-after'=>'120'));
  case 'invalid_json': return self_failure_response('{REMOTE_SECRET');
  case 'wrong_repository': return self_failure_response(array('full_name'=>'other/repository','private'=>false));
  case 'private_repository': return self_failure_response(array('full_name'=>'brock10t/WordPress-GitHub-Updater','private'=>true));
 }
 return null;
}
function self_failure_release( string $profile, array $release ): array {
 switch ( $profile ) {
  case 'invalid_tag': $release['tag_name']='latest'; break;
  case 'missing_asset': $release['assets']=array(); $release['zipball_url']='https://api.github.com/repos/brock10t/wordpress-github-updater/zipball/'.$release['tag_name']; break;
  case 'duplicate_asset': $release['assets'][]=$release['assets'][0]; break;
  case 'foreign_asset': $release['assets'][0]['browser_download_url']='https://evil.example/REMOTE_SECRET.zip'; break;
  case 'prerelease_only': $release['prerelease']=true; break;
  case 'draft_only': $release['draft']=true; break;
 }
 return $release;
}
/** Real minimal stored ZIP bytes; invalid payloads are never extracted or executed. */
function self_failure_zip( string $name, string $body ): string {
 $crc=crc32($body);$size=strlen($body);
 $local=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,0,$crc,$size,$size,strlen($name),0).$name.$body;
 $central=pack('VvvvvvvVVVvvvvvVV',0x02014b50,788,20,0,0,0,0,$crc,$size,$size,strlen($name),0,0,0,0,0100644<<16,0).$name;
 return $local.$central.pack('VvvvvVVv',0x06054b50,0,0,1,1,strlen($central),strlen($local),0);
}
function self_failure_package( string $profile, string $zip, string $version ): string {
 $bytes=file_get_contents($zip);
 if('zip_crc'===$profile){$lengths=unpack('vname/vextra',substr($bytes,26,4));$offset=30+$lengths['name']+$lengths['extra'];$bytes[$offset]=chr(ord($bytes[$offset])^1);return $bytes;}
 if('zip_path'===$profile){return self_failure_zip('../escape.php','<?php /* never extracted */');}
 if(!in_array($profile,array('package_version','package_uri','package_php','package_wordpress','package_dependency'),true)){return $bytes;}
 $declared='package_version'===$profile?'99.0':$version;
 $repository='package_uri'===$profile?'https://github.com/other/repo':'https://github.com/brock10t/wordpress-github-updater';
 if('package_wordpress'===$profile){return self_failure_zip('wordpress-github-updater/wordpress-github-updater.php',"<?php\n/*\nPlugin Name: Never executed package fixture\nVersion: $declared\nNetwork: true\nUpdate URI: $repository\nRequires at least: 99.0\n*/\n");}
 $extra='package_php'===$profile?"Requires PHP: 99.0\n":('package_dependency'===$profile?"Requires Plugins: other\n":'');
 return self_failure_zip('wordpress-github-updater/wordpress-github-updater.php',"<?php\n/*\nPlugin Name: Never executed package fixture\nVersion: $declared\nNetwork: true\nUpdate URI: $repository\n$extra*/\n");
}
function self_failure_run( string $case, array $state, string $basename, string $zip, int &$package_requests, int &$metadata_requests, string &$profile ): void {
 [$stage,$suffix]=self_failure_cases()[$case];
 self_assert('0.0.9'===get_plugins()[$basename]['Version']&&true===($GLOBALS['self_baseline_fixture_booted']??null),'Failed-check worker did not boot active baseline.');
 $extracts=0;$installs=0;$diagnostics=array();
 $extract=static function($pre)use(&$extracts){++$extracts;return $pre;};
 $install=static function($pre)use(&$installs){++$installs;return $pre;};
 $diagnostic=static function($plugin,$check)use($basename,&$diagnostics){if($plugin===$basename){$diagnostics[]=$check;}};
 add_filter('pre_unzip_file',$extract,-1000);add_filter('upgrader_pre_install',$install,-999);add_action('wordpress_github_updater_update_check_failed',$diagnostic,10,2);
 require_once WP_PLUGIN_DIR.'/wordpress-github-updater/includes/updates/class-self-update-metadata.php';
 $reader=new TenT\GitHubUpdater\Updates\Self_Update_Metadata();
 wp_update_plugins(array('self_failure'=>$case));$updates=get_site_transient('update_plugins');
 if('forced_refresh_failure'===$case){
  $stale=$updates;self_assert(isset($stale->response[$basename]),'Could not seed healthy self offer.');
  $profile='timeout';$failed=$reader->get(true);
  self_assert($failed instanceof WP_Error&&'github_updater_api_timeout'===$failed->get_error_code(),'Forced self refresh did not fail.');
  wp_update_plugins(array('self_forced_failure'=>true));$updates=get_site_transient('update_plugins');
 }
 if('package'===$stage){
  self_assert(isset($updates->response[$basename]),'Package failure needs a metadata offer before byte validation.');
  $skin=new WP_Ajax_Upgrader_Skin();$upgrader=new Plugin_Upgrader($skin);$result=$upgrader->upgrade($basename);
  self_assert(true!==$result&&in_array('github_updater_'.$suffix,$skin->get_errors()->get_error_codes(),true),'Unexpected package failure: '.implode(',',$skin->get_errors()->get_error_codes()));
  self_assert(1===$package_requests,'Package failure did not exercise one bounded download.');
 }else{
  self_assert(!isset($updates->response[$basename])&&!isset($updates->no_update[$basename]),'Unavailable self release became an offer or false healthy native no_update.');
  $result=$reader->get();
  if('empty'===$stage){self_assert($result instanceof TenT\GitHubUpdater\GitHub\Check_State&&!$result->is_error()&&'no_releases'===$result->status,'Completed empty scan was not distinguished from failure.');}
  else{
   self_assert($result instanceof WP_Error&&'github_updater_'.$suffix===$result->get_error_code(),'Unexpected metadata failure: '.($result instanceof WP_Error?$result->get_error_code():'healthy state'));
   self_assert((bool)$diagnostics,'Native metadata failure was not reported safely.');
   foreach($diagnostics as$check){self_assert($check->is_error()&&!str_contains(wp_json_encode($check->to_array()),'REMOTE_SECRET'),'Remote failure data leaked or became healthy state.');}
  }
  if(in_array($case,array('rate_limit','unavailable'),true)){$requests_before=$metadata_requests;$again=$reader->get(true);self_assert($again instanceof WP_Error&&'github_updater_'.$suffix===$again->get_error_code()&&$requests_before===$metadata_requests&&($again->get_error_data()['retry_at']??0)>time(),'Native self force bypassed server cooldown.');}
  if('forced_refresh_failure'===$case){
   // A stale core offer must still fail fresh guarded selection before package download.
   set_site_transient('update_plugins',$stale);$skin=new WP_Ajax_Upgrader_Skin();$upgrader=new Plugin_Upgrader($skin);$denied=$upgrader->upgrade($basename);
   self_assert(true!==$denied&&in_array('github_updater_api_timeout',$skin->get_errors()->get_error_codes(),true),'Unexpected stale-offer denial: '.implode(',',$skin->get_errors()->get_error_codes()));
  }
  self_assert(0===$package_requests,'Metadata failure unexpectedly downloaded a package.');
 }
 do_action('shutdown');remove_filter('pre_unzip_file',$extract,-1000);remove_filter('upgrader_pre_install',$install,-999);remove_action('wordpress_github_updater_update_check_failed',$diagnostic,10);
 self_assert(0===$extracts&&0===$installs,'Rejected self release reached extraction/deactivation.');
 self_assert($state['baseline_hash']===self_tree_hash(WP_PLUGIN_DIR.'/wordpress-github-updater'),'Failed self check/package changed installed baseline bytes.');
 self_assert(class_exists('TenT\\GitHubUpdater\\Plugin',false)&&has_filter('update_plugins_github.com')&&has_filter('upgrader_pre_download')&&has_action('admin_menu')&&is_plugin_active($basename),'Failed self check disabled updater/hooks.');
 self_assert(!file_exists(ABSPATH.'.maintenance')&&!file_exists(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/wordpress-github-updater')&&!glob(WP_TEMP_DIR.'/*'),'Failed self check leaked maintenance/backups/downloads.');
 global $wpdb;
 foreach(array('10t-gu-upgrade:'.substr(hash('sha256',realpath(WP_PLUGIN_DIR)),0,48),'10t-gu:'.substr(hash('sha256',DB_NAME.':'.$wpdb->options.':0:wordpress_github_updater_registry'),0,56))as$name){self_assert(null===$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$name)),'Failed self update leaked a lock.');}
 echo 'PASS: self scenario '.$case.' verified; active baseline/registry/hooks preserved, no extraction/deactivation and clean resources.' . "\n";
}
