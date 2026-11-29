<?php
/** Real-network management phases; loaded only by the owned Multisite fixture worker. */
use TenT\GitHubUpdater\Admin\Registry_Page;
use TenT\GitHubUpdater\Admin\Install_Page;
use TenT\GitHubUpdater\Admin_Nonce;
use TenT\GitHubUpdater\Registry\Registry;
use TenT\GitHubUpdater\Registry\Option_Storage;

ms_fixture_assert(isset($fixture,$state,$phase)&&defined('TEN_T_MS_FIXTURE_NETWORK'),'Owned network fixture required.');
require_once ABSPATH.'wp-admin/includes/admin.php';
require_once ABSPATH.'wp-admin/includes/plugin-install.php';
$managed='network-fixture/main.php';$new_plugin='new-network-fixture/custom.php';$repo='https://github.com/owner/network-fixture';
$session_user=get_userdata($state['admin_id']);
$_COOKIE[LOGGED_IN_COOKIE]=$session_user->user_login.'|'.(time()+3600).'|fixture-network-management-session|unused-signature';
if('other-network-activate'===$phase){
 $result=activate_plugin($basename,'',true);ms_fixture_assert(!is_wp_error($result)&&is_plugin_active_for_network($basename),'Second network activation failed.');
 echo "PASS: updater activated independently in second real network.\n";return;
}
ms_fixture_assert(class_exists(Registry_Page::class,false),'Network-active management components missing.');
$registry=new Registry();$management_page=new Registry_Page();$install_page=new Install_Page();
$key=Option_Storage::OPTION_NAME;
$notice_key=(new ReflectionMethod($management_page,'notice_key'))->invoke($management_page);
$preferences=static fn()=>array(get_site_option('active_sitewide_plugins'),get_option('active_plugins'),get_site_option('auto_update_plugins',array()));
$before_preferences=$preferences();
$make_zip=static function(string $name,string $body): string {
 $payload=gzdeflate($body);$crc=crc32($body);
 $local=pack('VvvvvvVVVvv',0x04034b50,20,0,8,0,0,$crc,strlen($payload),strlen($body),strlen($name),0).$name.$payload;
 $central=pack('VvvvvvvVVVvvvvvVV',0x02014b50,788,20,0,8,0,0,$crc,strlen($payload),strlen($body),strlen($name),0,0,0,0,0100644<<16,0).$name;
 return $local.$central.pack('VvvvvVVv',0x06054b50,0,0,1,1,strlen($central),strlen($local),0);
};
$new_body="<?php\n/*\nPlugin Name: New network fixture\nVersion: 1.0\nUpdate URI: https://github.com/owner/new-network-fixture\n*/\n\$GLOBALS['network_fixture_executed']=true;\n";
$zip=$make_zip($new_plugin,$new_body);$requests=array();
$http=static function($pre,$args,$url)use(&$requests,$zip){
 $requests[]=$url;
 $host=parse_url($url,PHP_URL_HOST);$path=parse_url($url,PHP_URL_PATH);
 if('api.wordpress.org'===$host&&in_array($path,array('/core/version-check/1.7/','/plugins/update-check/1.1/','/themes/update-check/1.1/'),true)){
  ms_fixture_assert(empty($args['stream']),'Core fixture checks must be metadata-only.');
  return array('response'=>array('code'=>200),'headers'=>array('content-type'=>'application/json'),'body'=>json_encode(array('offers'=>array(),'plugins'=>array(),'themes'=>array(),'no_update'=>array(),'translations'=>array())));
 }
 // Native post-install checks now include the active updater's built-in identity.
 $self_api='https://api.github.com/repos/brock10t/wordpress-github-updater';
 if($url===$self_api||in_array($url,array($self_api.'/releases?per_page=100&page=1',$self_api.'/releases?per_page=100&page=2'),true)){
  ms_fixture_assert(empty($args['stream']),'Self fixture checks must remain metadata-only.');
  $data=$url===$self_api?array('full_name'=>'brock10t/WordPress-GitHub-Updater','private'=>false):array();
  return array('response'=>array('code'=>200),'headers'=>array('content-type'=>'application/json'),'body'=>json_encode($data));
 }
 foreach(array('network-fixture'=>'1.1','new-network-fixture'=>'1.0','network-only-fixture'=>'1.0')as$repository=>$version){
  $api='https://api.github.com/repos/owner/'.$repository;
  if($url===$api){$data=array('full_name'=>'owner/'.$repository,'private'=>false);}
  elseif(str_starts_with($url,$api.'/releases?')){
   parse_str(parse_url($url,PHP_URL_QUERY),$query);
   $asset=array('id'=>10,'name'=>$repository.'.zip','state'=>'uploaded','size'=>'new-network-fixture'===$repository?strlen($zip):100,'url'=>$api.'/releases/assets/10','browser_download_url'=>'https://github.com/owner/'.$repository.'/releases/download/v'.$version.'/'.$repository.'.zip');
   $data='1'===$query['page']?array(array('id'=>1,'tag_name'=>'v'.$version,'draft'=>false,'prerelease'=>false,'published_at'=>'2026-11-28T12:00:00Z','assets'=>array($asset))):array();
  }elseif('new-network-fixture'===$repository&&$url===$api.'/releases/assets/10'&&!empty($args['stream'])){
   file_put_contents($args['filename'],$zip);return array('response'=>array('code'=>200),'headers'=>array(),'body'=>'');
  }else{continue;}
  return array('response'=>array('code'=>200),'headers'=>array('content-type'=>'application/json'),'body'=>json_encode($data));
 }
 $GLOBALS['ms_fixture_unexpected_endpoint']=(parse_url($url,PHP_URL_HOST)??'').(parse_url($url,PHP_URL_PATH)??'');throw new RuntimeException('Unexpected network fixture HTTP endpoint.');
};add_filter('pre_http_request',$http,1,3);
$fields=static fn(string $operation,string $target)=>array('plugin_basename'=>$target,'_wpnonce'=>wp_create_nonce(Admin_Nonce::action('10t_gu_'.$operation.('register'===$operation?'':'_'.$target))));
$handler=static function(string $operation,array $post)use($preferences): void {
 $before=$preferences();$_SERVER['REQUEST_METHOD']='POST';$_POST=$post;$redirected=false;
 $redirect=static function($url,$status)use(&$redirected){ms_fixture_assert($url===network_admin_url('plugins.php?page='.('install'===$_POST['fixture_operation']?'wordpress-github-updater-install':'wordpress-github-updater'))&&303===$status,'Network action redirect was not fixed/local303.');$redirected=true;throw new RuntimeException('fixture_redirect');};
 $_POST['redirect_to']='https://example.invalid/ignored';$_POST['_wp_http_referer']='https://example.invalid/ignored';
 $_POST['fixture_operation']=$operation;add_filter('wp_redirect',$redirect,10,2);
 try{do_action('network_admin_edit_10t_gu_'.$operation);}catch(RuntimeException $error){if('fixture_redirect'!==$error->getMessage()){throw $error;}}finally{remove_filter('wp_redirect',$redirect,10);$_SERVER['REQUEST_METHOD']='GET';}
 ms_fixture_assert($redirected&&$preferences()===$before,'Network handler changed activation/auto choices or did not redirect.');
};
$render=static function($page): string {ob_start();try{$page->render();return ob_get_contents();}finally{ob_end_clean();}};
$database_records=static function(int $id)use($wpdb,$key): array {
 $rows=$wpdb->get_results($wpdb->prepare("SELECT meta_value FROM $wpdb->sitemeta WHERE site_id=%d AND meta_key=%s",$id,$key),ARRAY_A);
 ms_fixture_assert(1===count($rows),'Expected exactly one registry envelope per network.');$value=maybe_unserialize($rows[0]['meta_value']);ms_fixture_assert(is_array($value)&&1===$value['schema_version']&&is_array($value['registrations']),'Registry SQL envelope malformed.');return $value['registrations'];
};
if(str_starts_with($phase,'lifecycle-')||'other-network-lifecycle'===$phase){require __DIR__.'/multisite-lifecycle.php';return;}
if('management-create'===$phase){
 mkdir(WP_PLUGIN_DIR.'/network-fixture');file_put_contents(WP_PLUGIN_DIR.'/'.$managed,"<?php\n/*\nPlugin Name: <script>Network fixture</script>\nVersion: 1.0\nUpdate URI: $repo\n*/\n");wp_clean_plugins_cache(false);
 do_action('network_admin_menu');ms_fixture_assert(has_action('network_admin_edit_10t_gu_register')&&has_action('network_admin_edit_10t_gu_install'),'Network menu routes missing.');
 $html=$render($management_page);ms_fixture_assert(str_contains($html,'network/edit.php?action=10t_gu_register')&&!str_contains($html,'network/admin-post.php'),'Network registration form target invalid.');
 $post=$fields('register',$managed)+array('repository_url'=>$repo);$handler('register',$post);
 ms_fixture_assert($registry->get($managed) instanceof TenT\GitHubUpdater\Registry\Registration&&isset($database_records(1)[$managed]),'Network registration was not persisted.');
 $html=$render($management_page);ms_fixture_assert(!str_contains($html,'<script>')&&str_contains($html,'&lt;script&gt;Network fixture')&&false===get_site_transient($notice_key),'Network registration notice/render unsafe or replayable.');
 $handler('check',$fields('check',$managed));ms_fixture_assert(3===count($requests)&&false===get_site_transient('update_plugins'),'Network check did not refresh selected metadata/invalidate native cache.');
 $state['first_notice_key']=$notice_key;$state['first_remove_nonce']=wp_create_nonce(Admin_Nonce::action('10t_gu_remove_'.$managed));
 $user=wp_insert_user(array('user_login'=>'ordinary-site-admin','user_pass'=>bin2hex(random_bytes(24)),'user_email'=>'site-admin@example.invalid','role'=>'administrator'));
 ms_fixture_assert(!is_wp_error($user),'Private ordinary site administrator creation failed.');$state['site_admin_id']=(int)$user;add_user_to_blog($state['second_blog'],$user,'administrator');
 require_once ABSPATH.'wp-admin/includes/upgrade.php';$state['other_domain']='other-'.$state['domain'];
 $populated=populate_network(2,$state['other_domain'],'fixture@example.invalid','Other private network','/',false);ms_fixture_assert(!is_wp_error($populated),'Second network creation failed.');
 $blog=wpmu_create_blog($state['other_domain'],'/','Other network main site',$state['admin_id'],array('public'=>0),2);ms_fixture_assert(!is_wp_error($blog),'Second network main site failed.');$state['other_blog']=(int)$blog;
 update_network_option(2,'main_site',$blog);update_network_option(2,'site_admins',array($session_user->user_login));
 echo "PASS: real Network Admin menu/forms/register/check/303/notices; SQL network envelope saved, ordinary site admin and second network created.\n";
}elseif('other-network-manage'===$phase){
 ms_fixture_assert(array()===$registry->all()&&false===get_site_option($key,false),'Second network inherited first registry.');
 $bad=$fields('remove',$managed);$bad['_wpnonce']=$state['first_remove_nonce'];$result=$management_page->process_request('remove',$bad,'POST');ms_fixture_assert(is_wp_error($result)&&'github_updater_invalid_nonce'===$result->get_error_code(),'First-network nonce accepted in second network.');
 $handler('register',$fields('register',$managed)+array('repository_url'=>$repo));
 ms_fixture_assert(isset($database_records(1)[$managed],$database_records(2)[$managed]),'Networks did not retain independent registries.');
 $html=$render($management_page);ms_fixture_assert(str_contains($html,'No current cached check')&&!str_contains($html,'Newer release in cached metadata:'),'Second network inherited first metadata.');
 ms_fixture_assert(false!==get_network_option(1,'_site_transient_'.$state['first_notice_key'],false),'Second network consumed first notice.');
 echo "PASS: second real network has independent registry/cache/notice scope; cross-network nonce rejected, same basename/repository allowed independently.\n";
}elseif('management-preview'===$phase){
 $_SERVER['REQUEST_METHOD']='POST';$_POST=array('repository_url'=>'https://github.com/owner/new-network-fixture','_wpnonce'=>wp_create_nonce(Admin_Nonce::action('10t_gu_install_preview')));
 // Review_Service is lazily loaded by the page's normal inspection boundary.
 $install_page->inspect_request();$review=(new ReflectionProperty($install_page,'preview'))->getValue($install_page);
 ms_fixture_assert($review instanceof TenT\GitHubUpdater\Installation\Review_Result,'Network preview failed.');$html=$render($install_page);
 ms_fixture_assert(str_contains($html,'network/edit.php?action=10t_gu_install')&&str_contains($html,'new-network-fixture/custom.php'),'Network review target/identity missing.');
 $state['review_token']=$review->review->token;
 $review_key='10t_gu_review_v1_network_1_user_'.$state['admin_id'];ms_fixture_assert(false!==get_site_option($review_key,false)&&false===get_option($review_key,false)&&!is_dir(WP_PLUGIN_DIR.'/new-network-fixture'),'Review was not network-scoped or installed prematurely.');
 echo "PASS: real Network Admin protected inspection/review, network-only review persistence, no installation or activation.\n";
}elseif('other-network-review-denied'===$phase){
 $result=$install_page->process_request('install',array('review_token'=>$state['review_token'],'_wpnonce'=>wp_create_nonce(Admin_Nonce::action('10t_gu_install_confirm_'.hash('sha256',$state['review_token'])))),'POST');
 ms_fixture_assert(is_wp_error($result)&&'github_updater_install_review_missing'===$result->get_error_code(),'Other network accepted a foreign review token.');
 ms_fixture_assert(false!==get_network_option(1,'10t_gu_review_v1_network_1_user_'.$state['admin_id'],false)&&!is_dir(WP_PLUGIN_DIR.'/new-network-fixture')&&array()===$requests,'Foreign confirmation consumed first review, installed files or fetched metadata.');
 echo "PASS: second network cannot consume first-network installation review, even with its own valid native nonce and superadmin capabilities.\n";
}elseif('management-install'===$phase){
 $install_errors=array();add_action('wp_error_added',static function($code)use(&$install_errors){if(is_string($code)&&str_starts_with($code,'github_updater_')){$install_errors[]=$code;}},10,1);
 $handler('install',array('review_token'=>$state['review_token'],'_wpnonce'=>wp_create_nonce(Admin_Nonce::action('10t_gu_install_confirm_'.hash('sha256',$state['review_token'])))));
 $install_notice=(new ReflectionMethod($install_page,'notice_key'))->invoke($install_page);$install_status=get_site_transient($install_notice);if(!is_array($install_status)||true!==($install_status['success']??false)){fwrite(STDERR,'Unexpected endpoint host/path: '.($GLOBALS['ms_fixture_unexpected_endpoint']??'none')."\n");fwrite(STDERR,'Network install diagnostic codes: '.implode(',',array_unique($install_errors))."\n");fwrite(STDERR,'Network install notice: '.(is_array($install_status)?($install_status['message']??'missing'):'missing')."\n");}
 ms_fixture_assert(is_file(WP_PLUGIN_DIR.'/'.$new_plugin)&&file_get_contents(WP_PLUGIN_DIR.'/'.$new_plugin)===$new_body&&isset($database_records(1)[$new_plugin]),'Network native install/registration failed.');
 $html=$render(new Install_Page());ms_fixture_assert(str_contains($html,'notice-success')&&str_contains($html,'Network activate plugin')&&str_contains(html_entity_decode($html,ENT_QUOTES),'networkwide=1'),'Network install notice/separate activation offer missing.');
 ms_fixture_assert(!is_plugin_active($new_plugin)&&empty($GLOBALS['network_fixture_executed'])&&false===get_site_option('10t_gu_review_v1_network_1_user_'.$state['admin_id'],false)&&array()===glob(WP_TEMP_DIR.'/*'),'Network install activated, retained review or leaked stage/ZIP.');
 echo "PASS: fresh-request native network installation/strict registration, consumed network review, separate Network activate link and no activation/temp leak.\n";
}elseif('management-read'===$phase){
 $expected=$database_records(1);ms_fixture_assert(isset($expected[$managed],$expected[$new_plugin])&&count($expected)===2,'Network registry records missing across requests.');
 foreach(array(1,$state['second_blog'])as$blog){switch_to_blog($blog);$actual=$registry->all();ms_fixture_assert(count($actual)===2&&array_keys($actual)===array_keys($expected)&&false===get_option($key,false)&&!is_plugin_active($new_plugin),'Sites do not share one network registry or have ordinary duplicates.');$html=$render($management_page);ms_fixture_assert(str_contains($html,'Newer release in cached metadata:')&&str_contains($html,'1.1</strong>'),'Shared cached check missing.');restore_current_blog();}
 ms_fixture_assert(array()===$requests&&!is_plugin_active_for_network($new_plugin),'Registry read refetched or activated managed plugin.');
 wp_set_current_user($state['site_admin_id']);ms_fixture_assert(!is_super_admin(),'Ordinary site admin unexpectedly super admin.');
 foreach(array('register','remove','check')as$operation){$result=$management_page->process_request($operation,$fields($operation,$managed)+array('repository_url'=>$repo),'POST');ms_fixture_assert(is_wp_error($result)&&'github_updater_admin_forbidden'===$result->get_error_code(),'Ordinary admin authorized network registry mutation.');}
 foreach(array('inspect','install')as$operation){$result=$install_page->process_request($operation,array(),'POST');ms_fixture_assert(is_wp_error($result)&&'github_updater_install_admin_forbidden'===$result->get_error_code(),'Ordinary admin authorized network installation.');}
  $deny_view=static fn()=>static function($message,$title,$args){ms_fixture_assert(403===($args['response']??null),'Denied view lacks403.');throw new RuntimeException('fixture_view_denied');};add_filter('wp_die_handler',$deny_view);
 try{foreach(array($management_page,$install_page)as$page){$denied=false;try{$page->render();}catch(RuntimeException $error){if('fixture_view_denied'!==$error->getMessage()){throw $error;}$denied=true;}ms_fixture_assert($denied,'Ordinary admin rendered network management.');}}finally{remove_filter('wp_die_handler',$deny_view);}
 wp_set_current_user($state['admin_id']);ms_fixture_assert($database_records(1)===$expected&&array()===$requests,'Denied user changed registry or fetched.');
 echo "PASS: fresh native SQL read from two sites shares one network registry and metadata without per-site copies/HTTP; ordinary site admin denied all management/install operations.\n";
}elseif('management-site-denied'===$phase){
 ms_fixture_assert(!is_network_admin(),'Wrong-context phase is not site admin.');
 foreach(array('register','remove','check')as$operation){$result=$management_page->process_request($operation,$fields($operation,$managed),'POST');ms_fixture_assert(is_wp_error($result)&&'github_updater_admin_forbidden'===$result->get_error_code(),'Superadmin bypassed Network Admin context.');}
 foreach(array('inspect','install')as$operation){$result=$install_page->process_request($operation,array(),'POST');ms_fixture_assert(is_wp_error($result)&&'github_updater_install_admin_forbidden'===$result->get_error_code(),'Superadmin bypassed Network Admin install context.');}
 ms_fixture_assert(array()===$requests,'Wrong-context request fetched metadata.');echo "PASS: real site-admin request context rejects even superadmin network registry management.\n";
}elseif('management-remove'===$phase){
 $other=$database_records(2);$hash=hash_file('sha256',WP_PLUGIN_DIR.'/'.$managed);
 $handler('remove',$fields('remove',$managed));$handler('remove',$fields('remove',$new_plugin));
 ms_fixture_assert(array()===$database_records(1)&&$database_records(2)===$other&&hash_file('sha256',WP_PLUGIN_DIR.'/'.$managed)===$hash&&file_get_contents(WP_PLUGIN_DIR.'/'.$new_plugin)===$new_body,'Network removals changed other network or installed files.');
 echo "PASS: network removals preserve code/choices and second-network records.\n";
}elseif('other-network-remove'===$phase){
 ms_fixture_assert(!is_plugin_active($new_plugin)&&array()===$database_records(1)&&isset($database_records(2)[$managed]),'First network removal leaked to second.');$handler('remove',$fields('remove',$managed));ms_fixture_assert(array()===$database_records(2),'Second-network removal failed.');
 echo "PASS: second network retains its own record until independently removed.\n";
}elseif('management-removed'===$phase){
 foreach(array(1,$state['second_blog'])as$blog){switch_to_blog($blog);ms_fixture_assert(array()===$registry->all()&&false===get_option($key,false),'Removal not shared or left site-local registry.');restore_current_blog();}
 ms_fixture_assert(array()===$database_records(1)&&array()===$database_records(2),'Network registry SQL cleanup incorrect.');echo "PASS: cross-request removals visible across both sites; exactly one empty envelope per network and no site-local registry.\n";
}
ms_fixture_assert($preferences()===$before_preferences,'Network management changed activation/automatic-update choices.');
