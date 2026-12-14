<?php
/** Start one owned loopback listener for the current private worker. */
ms_fixture_assert(!empty($state['live_health'])&&'1'===getenv('TEN_T_RUNTIME_MATRIX'),'Private live HTTP fixture required.');
switch_to_blog($state['second_blog']);
$socket=stream_socket_server('tcp://127.0.0.1:0',$number,$message);ms_fixture_assert(is_resource($socket),'Could not reserve loopback port.');$address=stream_socket_get_name($socket,false);fclose($socket);
$environment=getenv();$environment['TEN_T_HEALTH_FIXTURE']=$fixture;$environment['TEN_T_HEALTH_FATAL']=$failed&&'fatal'===$case?'1':'0';
$server=proc_open(array(PHP_BINARY,'-S',$address,__DIR__.'/http-health-router.php'),array(0=>array('file','/dev/null','r'),1=>array('file',$fixture.'/http-server.log','a'),2=>array('file',$fixture.'/http-server.log','a')),$pipes,null,$environment);
ms_fixture_assert(is_resource($server),'Could not start private HTTP server.');
register_shutdown_function(static function()use($server){if(is_resource($server)){proc_terminate($server);proc_close($server);}});
$ready=false;for($attempt=0;$attempt<60;++$attempt){$connection=@stream_socket_client('tcp://'.$address,$number,$message,0.05);if(is_resource($connection)){fclose($connection);$ready=true;break;}usleep(50000);}ms_fixture_assert($ready,'Private HTTP server not ready.');
$live_home='http://'.$address.'/second/';add_filter('home_url',static fn()=>$live_home);
$http_evidence_before=is_file($fixture.'/http-evidence.jsonl')?count(file($fixture.'/http-evidence.jsonl')):0;
add_filter('http_response',static function($response,$args,$url)use($live_home,$failed){if(str_starts_with($url,$live_home.'?')){ms_fixture_assert(!is_wp_error($response)&&in_array(wp_remote_retrieve_response_code($response),array(200,500),true)&&str_contains(wp_remote_retrieve_body($response),'###### wp_scraping_result_start:'),'Real HTTP did not return native scrape markers.');$GLOBALS['ms_live_transport_received']=true;}return $response;},10,3);
