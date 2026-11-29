<?php
/** All exposed administration actions fail closed before side effects. */
use TenT\GitHubUpdater\Admin\Registry_Page;
use TenT\GitHubUpdater\Admin\Install_Page;
use TenT\GitHubUpdater\Admin_Nonce;
require __DIR__ . '/support/admin-environment.php';
require dirname(__DIR__) . '/includes/admin/class-install-page.php';

$denials = 0;
function denied_admin_request($page, $operation, $post, $method): void {
 $before = serialize(array($GLOBALS['options'], $GLOBALS['networks'], $GLOBALS['plugins'], $GLOBALS['notices'], $GLOBALS['writes'], $GLOBALS['wpdb']->queries));
 $result = $page->process_request($operation, $post, $method);
 check_registry($result instanceof WP_Error, 'Denied '.$operation.' request returned no success');
 check_registry($before === serialize(array($GLOBALS['options'], $GLOBALS['networks'], $GLOBALS['plugins'], $GLOBALS['notices'], $GLOBALS['writes'], $GLOBALS['wpdb']->queries)), 'Denied '.$operation.' request has no registry/cache/installed/lock side effects');
 ++$GLOBALS['denials'];
}
foreach (array(false,true) as $multisite) {
 $admin_context=true; $network_context=$multisite; $network=1; $admin_blog=1;
 $options=array(); $networks=array(); $notices=array('update_plugins'=>(object)array('sentinel'=>true)); $plugins=array(); $writes=0; $fail_write=false;
 $all_permissions=array('install_plugins'=>true,'update_plugins'=>true,'manage_network_plugins'=>true);
 $permissions=$all_permissions; $hooks=array();
 $registry=new Registry_Page(); $installer=new Install_Page(); $registry->register_hooks(); $installer->register_hooks();
 foreach(array_keys($hooks) as $hook) { check_registry(!str_contains($hook,'nopriv'), 'No unauthenticated mutation handler'); }
 $scope=$multisite?':network:1':':site:1';
 $token=str_repeat('a',64);
 $operations=array(
  array($registry,'register','plugin_basename','fixture/main.php','10t_gu_register',array('update_plugins')),
  array($registry,'remove','plugin_basename','fixture/main.php','10t_gu_remove_fixture/main.php',array('update_plugins')),
  array($registry,'check','plugin_basename','fixture/main.php','10t_gu_check_fixture/main.php',array('update_plugins')),
  array($installer,'inspect','repository_url','https://github.com/owner/repo','10t_gu_install_preview',array('update_plugins','install_plugins')),
  array($installer,'install','review_token',$token,'10t_gu_install_confirm_'.hash('sha256',$token),array('update_plugins','install_plugins')),
 );
 foreach($operations as [$page,$operation,$field,$value,$purpose,$caps]) {
  check_registry(Admin_Nonce::action($purpose)===$purpose.$scope, 'Action binds exact site/network scope');
  $post=array($field=>$value,'_wpnonce'=>'nonce:'.$purpose.$scope);
  if('register'===$operation){$post['repository_url']='https://github.com/owner/repo';}
  foreach(array('GET','HEAD','PUT','DELETE') as $method) { denied_admin_request($page,$operation,$post,$method); }
  $admin_context=false; denied_admin_request($page,$operation,$post,'POST'); $admin_context=true;
  $network_context=!$multisite; denied_admin_request($page,$operation,$post,'POST'); $network_context=$multisite;
  foreach(array_merge($caps,$multisite?array('manage_network_plugins'):array()) as $cap) {
   $permissions[$cap]=false; denied_admin_request($page,$operation,$post,'POST'); $permissions=$all_permissions;
  }
  foreach(array('', 'expired', 'nonce:'.$purpose, 'nonce:'.$purpose.($multisite?':network:2':':site:2'), array('nonce'), false, null, 42, str_repeat('x',257)) as $nonce) {
   $bad=$post; $bad['_wpnonce']=$nonce; denied_admin_request($page,$operation,$bad,'POST');
  }
  $bad=$post; unset($bad['_wpnonce']); denied_admin_request($page,$operation,$bad,'POST');
  foreach(array(array(),false,null,42) as $bad_value) { $bad=$post;$bad[$field]=$bad_value;denied_admin_request($page,$operation,$bad,'POST'); }
  $bad=$post;unset($bad[$field]);denied_admin_request($page,$operation,$bad,'POST');
  // A valid action from another site/network must fail in this context, even with full capabilities.
  if($multisite){$network=2;}else{$admin_blog=2;}
  denied_admin_request($page,$operation,$post,'POST'); $network=1;$admin_blog=1;
  if(in_array($operation,array('remove','check','install'),true)) {
   $bad=$post;$bad[$field]='install'===$operation?str_repeat('b',64):'other/main.php';denied_admin_request($page,$operation,$bad,'POST');
  }
  $bad=$post;$bad[$field]=str_repeat('x','repository_url'===$field?2049:512);denied_admin_request($page,$operation,$bad,'POST');
  if('register'===$operation) {
   foreach(array('0','true','yes',array('1'),42,null,false) as $pending){$bad=$post;$bad['allow_pending']=$pending;denied_admin_request($page,$operation,$bad,'POST');}
   $bad=$post;$bad['repository_url']=str_repeat('x',2049);denied_admin_request($page,$operation,$bad,'POST');
  }
 }
 foreach(array($registry,$installer) as $page) {
  $permissions=array();
  try{$page->render();throw new LogicException('Unauthorized render succeeded');}catch(RuntimeException $error){check_registry('denied:403'===$error->getMessage(),'Unauthorized view rejected');}
  $permissions=$all_permissions;
 }
}
echo 'PASS: '.$denials." denied admin action requests, site/network scope, caps/context/method/scalar/bounds/nonces/target binding; no HTTP, writes, cache invalidation or lock queries. Network context doubled.\n";
