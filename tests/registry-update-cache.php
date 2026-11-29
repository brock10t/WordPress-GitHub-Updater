<?php
/** Registry changes invalidate native offers while keeping saved state on clear failure. */
use TenT\GitHubUpdater\Registry\Registry;
use TenT\GitHubUpdater\Registry\Registration;
require __DIR__.'/support/registry-environment.php';
foreach(array(false,true) as $multisite) {
 $options=array();$networks=array();$network=1;$writes=0;$fail_write=false;
 $permissions=array('update_plugins'=>true,'manage_network_plugins'=>true);
 $plugins=array('fixture/main.php'=>array('UpdateURI'=>'https://github.com/owner/repo'));
 $registry=new Registry();$clears=0;
 $registry_transient_observer=function($key)use(&$clears,$wpdb) { check_registry('update_plugins'===$key && $wpdb->locked,'Native invalidation inside registry lease');++$clears; };
 $notices=array('update_plugins'=>(object)array('old'=>true),'repository_metadata'=>array('keep'=>true));
 check_registry($registry->register('fixture/main.php','https://github.com/owner/repo',false) instanceof Registration,'Registration saved');
 check_registry(!isset($notices['update_plugins']) && $notices['repository_metadata']===array('keep'=>true) && 1===$clears,'Register invalidates native cache only');
 $notices['update_plugins']=(object)array('old'=>true);
 check_registry(true===$registry->remove('fixture/main.php') && !isset($notices['update_plugins']) && 2===$clears,'Removal invalidates stale offers');
 $registry_fail_cache_clear=true;$notices['update_plugins']=(object)array('old'=>true);
 expect_registry_error($registry->register('fixture/main.php','https://github.com/owner/repo',false),'github_updater_registry_update_cache_clear_failed');
 check_registry($registry->get('fixture/main.php') instanceof Registration && isset($notices['update_plugins']),'Clear failure leaves successful registration saved');
 expect_registry_error($registry->remove('fixture/main.php'),'github_updater_registry_update_cache_clear_failed');
 check_registry(array()===$registry->all() && isset($notices['update_plugins']),'Clear failure leaves successful removal saved');
 $registry_fail_cache_clear=false;$fail_write=true;$before=$clears;
 expect_registry_error($registry->register('fixture/main.php','https://github.com/owner/repo',false),'github_updater_registry_write_failed');
 check_registry($before===$clears && isset($notices['update_plugins']),'Failed save never invalidates unrelated native offers');
 $fail_write=false;$permissions['update_plugins']=false;
 expect_registry_error($registry->register('fixture/main.php','https://github.com/owner/repo',false),'github_updater_registry_forbidden');
 check_registry($before===$clears && !$wpdb->locked,'Denied mutation does not clear native cache or retain lease');
 unset($registry_transient_observer);
}
echo "PASS: registration/removal native cache invalidation under lease, unrelated metadata preservation, failed-save behavior and saved-change reporting after cache-clear failure; network storage doubled.\n";
