<?php
/** Native managed-plugin replacement on a real owned two-site network. */
ms_fixture_assert(!empty($state['updates'])&&'1'===getenv('TEN_T_RUNTIME_MATRIX'),'Private Multisite update fixture required.');
require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/update.php';require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';ms_fixture_assert(WP_Filesystem(),'Direct filesystem unavailable.');
$slugs=array('ms-managed','ms-network','ms-other');$normal='ms-managed/main.php';$network='ms-network/main.php';$other='ms-other/main.php';
$body=static fn($slug,$version)=>"<?php\n/*\nPlugin Name: Multisite update fixture $slug\nVersion: $version\nRequires at least: 6.6\nRequires PHP: 8.2\n".('ms-network'===$slug?"Network: true\n":'').'Update URI: '.('ms-other'===$slug?'https://example.test/provider':'https://github.com/owner/'.$slug)."\n*/\n\$GLOBALS['ms_update_loaded']['$slug']='$version';\n";
$zip=static function($name,$body){$payload=gzdeflate($body);$crc=crc32($body);$local=pack('VvvvvvVVVvv',0x04034b50,20,0,8,0,0,$crc,strlen($payload),strlen($body),strlen($name),0).$name.$payload;$central=pack('VvvvvvvVVVvvvvvVV',0x02014b50,788,20,0,8,0,0,$crc,strlen($payload),strlen($body),strlen($name),0,0,0,0,0100644<<16,0).$name;return $local.$central.pack('VvvvvVVv',0x06054b50,0,0,1,1,strlen($central),strlen($local),0);};
$prefs=static function()use($wpdb,$state){$rows=$wpdb->get_results($wpdb->prepare("SELECT meta_key,meta_value FROM $wpdb->sitemeta WHERE site_id=%d AND meta_key IN ('wordpress_github_updater_registry','active_sitewide_plugins','auto_update_plugins','auto_plugin_theme_update_emails') ORDER BY meta_key",1),ARRAY_A);foreach(array(1,$state['second_blog'])as$blog){$table=$wpdb->get_blog_prefix($blog).'options';$rows[]=$wpdb->get_results("SELECT option_name,option_value FROM `$table` WHERE option_name IN ('active_plugins','auto_update_plugins','wordpress_github_updater_registry','cron') ORDER BY option_name",ARRAY_A);}return hash('sha256',serialize($rows));};
$updater_hash=static function(){$result=array();$root=WP_PLUGIN_DIR.'/wordpress-github-updater';foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS))as$file){$result[substr($file->getPathname(),strlen($root)+1)]=hash_file('sha256',$file->getPathname());}ksort($result);return hash('sha256',serialize($result));};
if('updates-prepare'===$phase){
 foreach($slugs as$slug){mkdir(WP_PLUGIN_DIR.'/'.$slug);file_put_contents(WP_PLUGIN_DIR.'/'.$slug.'/main.php',$body($slug,'1.0'));}wp_clean_plugins_cache(false);
 $registry=new TenT\GitHubUpdater\Registry\Registry();foreach(array($normal,$network)as$plugin){ms_fixture_assert(!is_wp_error($registry->register($plugin,'https://github.com/owner/'.dirname($plugin),false)),'Network registry setup failed.');}
 ms_fixture_assert(!is_wp_error(activate_plugin($network,'',true)),'Network plugin setup failed.');ms_fixture_assert(!is_wp_error(activate_plugin($other,'',false)),'Unrelated site activation setup failed.');
 switch_to_blog($state['second_blog']);ms_fixture_assert(!is_wp_error(activate_plugin($normal,'',false)),'Second-site activation setup failed.');restore_current_blog();
 update_site_option('auto_update_plugins',array($normal,$network));foreach(array(1,$state['second_blog'])as$blog){switch_to_blog($blog);update_option('auto_update_plugins',array($normal));restore_current_blog();}
 $state['updates_updater_hash']=$updater_hash();echo "PASS: real Multisite update registry/network/site activation and auto choices prepared.\n";return;
}
$case=preg_replace('/\Aupdates-(?:verify-)?/','',$phase);$cases=array('manual-site','manual-network','manual-post-failure','auto-inactive','auto-site','auto-network','auto-optout','auto-fatal','auto-loopback','auto-install-failure','bulk-success','bulk-invalid');ms_fixture_assert(in_array($case,$cases,true),'Unknown Multisite update case.');
if(str_starts_with($phase,'updates-verify-')){
 ms_fixture_assert(get_current_blog_id()===$state['second_blog']&&!is_network_admin()&&$prefs()===$state['updates_case_prefs'],'Fresh second-site context/preferences mismatch.');
 foreach($slugs as$slug){$want=$state['updates_expected'][$slug];ms_fixture_assert(file_get_contents(WP_PLUGIN_DIR.'/'.$slug.'/main.php')===$body($slug,$want),'Fresh shared installed bytes mismatch.');if(is_plugin_active($slug.'/main.php')){ms_fixture_assert(($GLOBALS['ms_update_loaded'][$slug]??null)===$want,'Fresh active site/network code version mismatch.');}}
 ms_fixture_assert($updater_hash()===$state['updates_updater_hash']&&false===get_option('wordpress_github_updater_registry'),'Updater changed or site-local registry created.');
 ms_fixture_assert(has_filter('update_plugins_github.com')&&has_filter('upgrader_pre_download'),'Fresh second site lost native updater hooks.');
 $record=(new TenT\GitHubUpdater\Registry\Registry())->get($normal);ms_fixture_assert(!is_wp_error($record),'Fresh second site lost shared registration.');
 echo 'PASS: Multisite fresh verification '.$case.', shared files/code/preferences/registry preserved.'."\n";return;
}
// Reset only owned test code/choices before each independent operation; never user data.
$GLOBALS['ms_updates_setup']=true;
try{
 foreach($slugs as$slug){file_put_contents(WP_PLUGIN_DIR.'/'.$slug.'/main.php',$body($slug,'1.0'));}wp_clean_plugins_cache(false);
 update_site_option('auto_update_plugins','auto-optout'===$case?array():array($normal,$network));
 switch_to_blog($state['second_blog']);if('auto-inactive'===$case){deactivate_plugins($normal,true,false);}else{ms_fixture_assert(!is_wp_error(activate_plugin($normal,'',false)),'Restore fixture site activation failed.');}restore_current_blog();
}finally{$GLOBALS['ms_updates_setup']=false;}
if('auto-site'===$case){switch_to_blog($state['second_blog']);}
$before=$prefs();$packages=array();foreach($slugs as$slug){$packages[$slug]=$zip($slug.'/main.php',$body($slug,'1.1'));}
$downloads=array();$health=0;
$names=array('10t-gu-upgrade:'.substr(hash('sha256',realpath(WP_PLUGIN_DIR)),0,48),'10t-gu:'.substr(hash('sha256',DB_NAME.':'.$wpdb->sitemeta.':1:wordpress_github_updater_registry'),0,56));
$owns=static function()use($wpdb,$names){foreach($names as$name){ms_fixture_assert('1'===(string)$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()',$name)),'Multisite update lost physical/network registry lease.');}};
$http=static function($pre,$args,$url)use($case,$packages,$slugs,&$downloads,&$health,$owns){
 parse_str(parse_url($url,PHP_URL_QUERY)??'',$query);
 if(isset($query['wp_scrape_key'])){++$health;$owns();ms_fixture_assert(is_file(ABSPATH.'.maintenance')&&(is_file(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/ms-network/main.php')||('auto-site'===$case&&is_file(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/ms-managed/main.php'))),'Multisite health lost maintenance/backup.');if('auto-loopback'===$case){return new WP_Error('ms_fixture_loopback','Injected loopback failure.');}$key=$query['wp_scrape_key'];$value='auto-fatal'===$case?wp_json_encode(array('type'=>E_ERROR,'message'=>'Injected network fixture fatal.')):'true';return array('response'=>array('code'=>200),'headers'=>array(),'body'=>"###### wp_scraping_result_start:$key ######$value###### wp_scraping_result_end:$key ######");}
 $self='https://api.github.com/repos/brock10t/wordpress-github-updater';
 if($url===$self){$data=array('full_name'=>'brock10t/WordPress-GitHub-Updater','private'=>false);}elseif(str_starts_with($url,$self.'/releases?')){$data=array();}
 elseif('api.wordpress.org'===parse_url($url,PHP_URL_HOST)){$data=array('plugins'=>array('ms-other/main.php'=>array('slug'=>'ms-other','plugin'=>'ms-other/main.php','new_version'=>'1.1','package'=>'https://updates.example.test/ms-other.zip')),'no_update'=>array(),'translations'=>array(),'offers'=>array(),'themes'=>array());}
 else{
  foreach(array('ms-managed','ms-network')as$slug){$api='https://api.github.com/repos/owner/'.$slug;if($url===$api){$data=array('full_name'=>'owner/'.$slug,'private'=>false);break;}if(str_starts_with($url,$api.'/releases?')){$data=($query['page']??'')==='1'?array(array('id'=>1,'tag_name'=>'v1.1','draft'=>false,'prerelease'=>false,'published_at'=>'2026-12-13T12:00:00Z','assets'=>array(array('id'=>10,'name'=>$slug.'.zip','state'=>'uploaded','size'=>strlen($packages[$slug]),'url'=>$api.'/releases/assets/10','browser_download_url'=>'https://github.com/owner/'.$slug.'/releases/download/v1.1/'.$slug.'.zip')))):array();break;}if($url===$api.'/releases/assets/10'){$selected=$slug;break;}}
  if('https://updates.example.test/ms-other.zip'===$url){$selected='ms-other';}
  if(isset($selected)){ms_fixture_assert(!empty($args['stream']),'Package must stream.');$downloads[]=$selected;$bytes=$packages[$selected];if('bulk-invalid'===$case&&'ms-managed'===$selected){$bytes[0]='!';}file_put_contents($args['filename'],$bytes);return array('response'=>array('code'=>200),'headers'=>array(),'body'=>'');}
  ms_fixture_assert(isset($data),'Unexpected Multisite update HTTP endpoint.');
 }
 return array('response'=>array('code'=>200),'headers'=>array('content-type'=>'application/json'),'body'=>wp_json_encode($data));
};add_filter('pre_http_request',$http,1,3);
$pre_install=static function($value,$extra)use($owns,$normal,$network){if(!is_wp_error($value)&&in_array($extra['plugin']??null,array($normal,$network),true)){$owns();}return $value;};add_filter('upgrader_pre_install',$pre_install,-999,2);
$injected=null;if(in_array($case,array('manual-post-failure','auto-install-failure'),true)){$injected=static fn()=>new WP_Error('ms_fixture_post_error','Injected Multisite post-install failure.');add_filter('upgrader_post_install',$injected,99);}
wp_update_plugins(array('ms_fixture'=>true));$updates=get_site_transient('update_plugins');foreach(array($normal,$network,$other)as$plugin){ms_fixture_assert(($updates->response[$plugin]->new_version??null)==='1.1','Native network update offer missing.');}
$expected=array_fill_keys($slugs,'1.0');$failed=in_array($case,array('manual-post-failure','auto-fatal','auto-loopback','auto-install-failure'),true);
if(str_starts_with($case,'bulk-')){
 $order=array($other,$normal,$network);ob_start();try{$result=(new Plugin_Upgrader(new Bulk_Plugin_Upgrader_Skin()))->bulk_upgrade($order,array('clear_update_cache'=>false));}finally{ob_end_clean();}
 ms_fixture_assert(is_array($result)&&array_keys($result)===$order,'Multisite bulk item results/order changed.');foreach($order as$plugin){$bad='bulk-invalid'===$case&&$plugin===$normal;ms_fixture_assert($bad?is_wp_error($result[$plugin]):is_array($result[$plugin]),'Multisite bulk per-item result wrong.');if(!$bad){$expected[dirname($plugin)]='1.1';}}
 ms_fixture_assert($downloads===array('ms-other','ms-managed','ms-network'),'Multisite bulk source order/fallback changed.');
}else{
 $target=in_array($case,array('manual-site','auto-site','auto-inactive'),true)?$normal:$network;
 if(str_starts_with($case,'auto-')){$auto=new WP_Automatic_Updater();ms_fixture_assert($auto->should_update('plugin',$updates->response[$target],WP_PLUGIN_DIR)===('auto-optout'!==$case),'Multisite automatic eligibility wrong.');$result=$auto->update('plugin',$updates->response[$target]);}
 else{$skin=new WP_Ajax_Upgrader_Skin();$result=(new Plugin_Upgrader($skin))->upgrade($target);}
 if('auto-optout'===$case){ms_fixture_assert(false===$result&&array()===$downloads,'Network opt-out bypassed.');}
 elseif($failed){$codes=is_wp_error($result)?$result->get_error_codes():(isset($skin)?$skin->get_errors()->get_error_codes():array());ms_fixture_assert(in_array(in_array($case,array('auto-fatal','auto-loopback'),true)?'plugin_update_fatal_error_rollback_successful':'ms_fixture_post_error',$codes,true),'Native Multisite failure/rollback status wrong.');}
 else{ms_fixture_assert(true===$result,'Native Multisite update failed.');$expected[dirname($target)]='1.1';}
 if('auto-optout'!==$case){ms_fixture_assert($downloads===array(dirname($target)),'Wrong Multisite package downloads.');}
}
if($injected){remove_filter('upgrader_post_install',$injected,99);}
$want_health=in_array($case,array('auto-site','auto-network','auto-fatal','auto-loopback'),true)?1:0;ms_fixture_assert($want_health===$health,'Multisite native health eligibility/count wrong.');
do_action('shutdown');foreach($names as$name){ms_fixture_assert(null===$wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s)',$name)),'Multisite update lease leaked.');}
foreach($slugs as$slug){ms_fixture_assert(scandir(WP_PLUGIN_DIR.'/'.$slug)===array('.','..','main.php'),'Multisite fixture file inventory changed.');ms_fixture_assert(file_get_contents(WP_PLUGIN_DIR.'/'.$slug.'/main.php')===$body($slug,$expected[$slug]),'Multisite installed/rollback bytes wrong.');}
ms_fixture_assert($before===$prefs()&&$updater_hash()===$state['updates_updater_hash']&&!file_exists(ABSPATH.'.maintenance')&&!glob(WP_TEMP_DIR.'/*'),'Multisite files/preferences/maintenance/temp changed.');
foreach($slugs as$slug){ms_fixture_assert(!file_exists(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/'.$slug),'Multisite backup leaked.');}
$state['updates_expected']=$expected;$state['updates_case_prefs']=$before;
if('auto-site'===$case){restore_current_blog();}
echo 'PASS: Multisite native update '.$case.', exact bytes/results/leases/cleanup and SQL site/network preferences preserved.'."\n";
