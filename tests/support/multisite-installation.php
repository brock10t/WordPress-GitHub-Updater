<?php
/** Native ZIP-install phases; loaded only by the owned disposable Multisite worker. */
ms_fixture_assert(!empty($state['zip_install'])&&'1'===getenv('TEN_T_RUNTIME_MATRIX'),'Private ZIP audit mode required.');
$installed_root=WP_PLUGIN_DIR.'/wordpress-github-updater';
$inventory=static function($root){
 $files=array();
 foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS))as$file){
  ms_fixture_assert(!$file->isLink()&&$file->isFile(),'Unexpected installed entry.');
  $files[substr($file->getPathname(),strlen($root)+1)]=hash_file('sha256',$file->getPathname());
 }
 ksort($files);return $files;
};
if('zip-install'===$phase){
 ms_fixture_assert(is_network_admin()&&current_user_can('install_plugins')&&!is_plugin_active($basename)&&!class_exists('TenT\\GitHubUpdater\\Plugin',false),'ZIP install must start inactive in Network Admin.');
 require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';WP_Filesystem();
 ms_fixture_assert($GLOBALS['wp_filesystem'] instanceof WP_Filesystem_Direct&&$GLOBALS['wp_filesystem']->delete($installed_root,true)&&!file_exists($installed_root),'Cannot remove known inactive source copy.');wp_clean_plugins_cache(false);
 $registry=get_site_option('wordpress_github_updater_registry');$auto=get_site_option('auto_update_plugins');
 $skin=new WP_Ajax_Upgrader_Skin();$upgrader=new Plugin_Upgrader($skin);$result=$upgrader->install('/workspace/wordpress-github-updater.zip');
 ms_fixture_assert(true===$result&&!$skin->get_errors()->has_errors()&&!is_plugin_active($basename),'Native Network Admin ZIP installation failed or activated plugin.');
 $expected=array();$zip=new ZipArchive();ms_fixture_assert(true===$zip->open('/workspace/wordpress-github-updater.zip'),'Cannot inspect built review ZIP.');
 for($i=0;$i<$zip->numFiles;++$i){$name=$zip->getNameIndex($i);ms_fixture_assert(str_starts_with($name,'wordpress-github-updater/'),'Unexpected release root.');if(!str_ends_with($name,'/')){$expected[substr($name,25)]=hash('sha256',$zip->getFromIndex($i));}}
 $zip->close();ksort($expected);$state['zip_files']=$expected;ms_fixture_assert($inventory($installed_root)===$expected,'Installed bytes differ from complete release ZIP.');
 $headers=get_plugins()[$basename]??array();ms_fixture_assert('10T GitHub Updater'===($headers['Name']??'')&&true===$headers['Network']&&'8.2'===$headers['RequiresPHP']&&'6.6'===$headers['RequiresWP'],'Native installed headers mismatch.');
 ms_fixture_assert($registry===get_site_option('wordpress_github_updater_registry')&&$auto===get_site_option('auto_update_plugins'),'ZIP install changed registry/auto choices.');
 echo "PASS: native Network Admin ZIP installation remains inactive, exact complete bytes and headers, unchanged registry/auto choices.\n";
}else{
 ms_fixture_assert($inventory($installed_root)===$state['zip_files'],'Installed ZIP files changed across network lifecycle.');
 if('zip-state'===$phase){
  ms_fixture_assert(is_plugin_active_for_network($basename)&&false===get_site_option('wordpress_github_updater_registry'),'Activation persisted an unexpected self registration.');
  $managed='zip-managed/main.php';mkdir(WP_PLUGIN_DIR.'/zip-managed');file_put_contents(WP_PLUGIN_DIR.'/'.$managed,"<?php\n/*\nPlugin Name: ZIP lifecycle managed fixture\nVersion: 1.0\nUpdate URI: https://github.com/owner/zip-managed\n*/\n");wp_clean_plugins_cache(false);
  $record=(new TenT\GitHubUpdater\Registry\Registry())->register($managed,'https://github.com/owner/zip-managed',false);ms_fixture_assert(!is_wp_error($record),'Shared registry fixture creation failed.');
  update_site_option('auto_update_plugins',array($managed));
  foreach(array(1,$state['second_blog'])as$blog){switch_to_blog($blog);update_option('active_plugins',array($managed));update_option('auto_update_plugins',array($managed));restore_current_blog();}
  $state['zip_registry']=get_site_option('wordpress_github_updater_registry');$state['zip_auto']=get_site_option('auto_update_plugins');$state['zip_managed_hash']=hash_file('sha256',WP_PLUGIN_DIR.'/'.$managed);
  ms_fixture_assert(isset($state['zip_registry']['registrations'][$managed]),'Actual shared registry SQL missing record.');
  echo "PASS: prepared nonempty shared registry and managed site/automatic choices using installed ZIP components.\n";
 }else{
  $managed='zip-managed/main.php';ms_fixture_assert($state['zip_registry']===get_site_option('wordpress_github_updater_registry')&&$state['zip_auto']===get_site_option('auto_update_plugins')&&$state['zip_managed_hash']===hash_file('sha256',WP_PLUGIN_DIR.'/'.$managed),'Network registry/auto/managed bytes changed.');
  foreach(array(1,$state['second_blog'])as$blog){switch_to_blog($blog);ms_fixture_assert(array($managed)===get_option('active_plugins')&&array($managed)===get_option('auto_update_plugins')&&false===get_option('wordpress_github_updater_registry'),'Site choices changed or site-local registry created.');restore_current_blog();}
  if('zip-second-boot'===$phase||'zip-deactivate'===$phase){
   ms_fixture_assert(is_plugin_active_for_network($basename)&&class_exists('TenT\\GitHubUpdater\\Plugin',false)&&has_filter('update_plugins_github.com')&&has_filter('upgrader_pre_download'),'Installed ZIP did not load fresh network hooks.');
   if('zip-second-boot'===$phase){
    ms_fixture_assert(get_current_blog_id()===$state['second_blog']&&!is_network_admin(),'Fresh second-site request did not select intended site.');
    $record=(new TenT\GitHubUpdater\Registry\Registry())->get($managed);ms_fixture_assert(!is_wp_error($record)&&$record->plugin_basename===$managed,'Second site cannot read shared registry.');
    $denied=(new TenT\GitHubUpdater\Admin\Registry_Page())->process_request('register',array(),'POST');ms_fixture_assert(is_wp_error($denied)&&'github_updater_admin_forbidden'===$denied->get_error_code(),'Site admin bypassed Network Admin management.');
   }else{ms_fixture_assert(is_network_admin(),'Network deactivation context mismatch.');deactivate_plugins($basename,false,true);ms_fixture_assert(!is_plugin_active_for_network($basename),'Native network deactivation failed.');}
  }else{
   ms_fixture_assert(!is_plugin_active($basename)&&!class_exists('TenT\\GitHubUpdater\\Plugin',false)&&!has_filter('update_plugins_github.com')&&!has_filter('upgrader_pre_download')&&!has_action('network_admin_edit_10t_gu_register'),'Deactivated installed ZIP loads updater hooks.');
   if('zip-second-inactive'===$phase){ms_fixture_assert(get_current_blog_id()===$state['second_blog'],'Inactive fresh second site mismatch.');}
  }
  ms_fixture_assert($state['zip_registry']===get_site_option('wordpress_github_updater_registry')&&$state['zip_auto']===get_site_option('auto_update_plugins')&&$inventory($installed_root)===$state['zip_files'],'Lifecycle mutation changed retained bytes/preferences.');
  echo 'PASS: ZIP network lifecycle '.$phase.', exact files/shared registry/site and automatic choices preserved.'."\n";
 }
}
ms_fixture_assert(!file_exists(ABSPATH.'.maintenance'),'Native ZIP installation left maintenance mode.');
