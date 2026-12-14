<?php
/** Execute core's actual persisted recurring cron job and verify native notifications. */
single_http_assert(!empty($state['scheduled'])&&!defined('DOING_CRON'),'Fresh private scheduled worker required.');
wp_set_current_user(0);single_http_assert(0===get_current_user_id(),'Cron retained an authenticated actor.');
// Only this worker's randomly prefixed private cron option is deliberately prepared.
update_option('cron',array('version'=>2));$due=time()-5;$sentinel=time()+7200;$sentinel_args=array('retained-private-event');
single_http_assert(true===wp_schedule_event($due,'twicedaily','wp_maybe_auto_update')&&true===wp_schedule_single_event($sentinel,'single_http_sentinel',$sentinel_args),'Persisted scheduling failed.');
single_http_assert(wp_next_scheduled('wp_maybe_auto_update')===$due,'Due cron event not persisted.');
$emails=array();$email_types=array();$completions=0;$result=false;$history_before=get_option('auto_plugin_theme_update_emails',array());
add_filter('automatic_updates_send_debug_email','__return_false');
if('silent'===$phase){add_filter('auto_plugin_update_send_email','__return_false');}
if($skip){add_filter('pre_option_auto_update_plugins',$deny,20);}
add_filter('auto_plugin_theme_update_email',static function($email,$type,$success,$failure)use(&$email_types,$managed,$failing){$email_types[]=$type;single_http_assert($type===($failing?'fail':'success'),'Native notification classification wrong.');$items=$failing?($failure['plugin']??array()):($success['plugin']??array());single_http_assert(count($items)===1&&$items[0]->item->plugin===$managed&&str_contains($email['body'],'HTTP managed fixture')&&str_contains($email['body'],'1.1')&&''!==$email['subject'],'Native notification plugin/version/body mismatch.');return $email;},10,4);
add_filter('pre_wp_mail',static function($pre,$atts)use(&$emails){$emails[]=$atts;return true;},9,2);
add_action('automatic_updates_complete',static function($results)use(&$completions,&$result,$managed){++$completions;single_http_assert(defined('DOING_CRON')&&DOING_CRON&&doing_action('wp_maybe_auto_update')&&0===get_current_user_id(),'Update did not run through unauthenticated native cron hook.');single_http_assert(array_keys($results)===array('plugin')&&count($results['plugin'])===1&&$results['plugin'][0]->item->plugin===$managed,'Unexpected scheduled result items.');single_http_assert(false!==get_option('auto_updater.lock'),'Native auto-updater lock absent during completion.');$result=$results['plugin'][0]->result;});
$GLOBALS['single_http_cron_finalize']=static function()use(&$complete,&$state,$fixture,$phase,$skip,$package_failure,&$package_errors,$failing,&$result,&$downloads,&$health,$observer,&$checked,$names,$wpdb,&$server,$before_rows,&$transport_error,&$response_seen,$inventory,$target,$prefs,$managed,$other,$sentinel,$sentinel_args,&$emails,&$email_types,&$completions,$history_before){
 unset($GLOBALS['single_http_cron_finalize']);
 single_http_assert(defined('DOING_CRON')&&DOING_CRON&&1===did_action('wp_maybe_auto_update'),'Native cron dispatcher did not fire exactly once.');
 $next=wp_next_scheduled('wp_maybe_auto_update');single_http_assert(is_int($next)&&$next>time()&&wp_get_schedule('wp_maybe_auto_update')==='twicedaily'&&wp_next_scheduled('single_http_sentinel',$sentinel_args)===$sentinel,'Native recurrence/sentinel changed.');
 single_http_assert(false===get_transient('doing_cron')&&false===get_option('auto_updater.lock'),'Native cron/automatic SQL lock leaked.');
 single_http_assert($completions===($skip?0:1),'Native completion callback count wrong.');
 $mail_expected=!in_array($phase,array('repeatpackage','silent','optout'),true);single_http_assert(count($emails)===($mail_expected?1:0)&&count($email_types)===($mail_expected?1:0),'Native mail count/dedup/notification preference wrong: '.wp_json_encode(array('case'=>$phase,'count'=>count($emails),'types'=>$email_types,'before'=>$history_before,'after'=>get_option('auto_plugin_theme_update_emails',array()))));
 if($mail_expected){single_http_assert($emails[0]['to']===get_site_option('admin_email')&&str_contains($emails[0]['message'],'HTTP managed fixture')&&str_contains($emails[0]['message'],'1.1'),'Captured wp_mail recipient/body wrong.');}
 $expected_history=array($other=>'9.9');if($failing){$expected_history[$managed]='1.1';}single_http_assert(get_option('auto_plugin_theme_update_emails',array())===$expected_history,'Persisted native failure-email history wrong.');
 require __DIR__.'/single-http-finish.php';
 single_http_assert($prefs()===$state['prefs']&&!file_exists(ABSPATH.'.maintenance')&&!file_exists(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/http-managed')&&!glob(WP_TEMP_DIR.'/*'),'Scheduled final SQL/files/temp mismatch.');
 echo 'EVIDENCE: native cron '.wp_json_encode(array('case'=>$phase,'unauthenticated'=>true,'completed'=>$completions,'mail_types'=>$email_types,'mail_count'=>count($emails),'recurrence'=>'twicedaily','sentinel_preserved'=>true,'cron_lock_released'=>true,'automatic_lock_released'=>true,'history_preserved'=>true))."\n";
 $state['completed'][$phase]=true;single_http_save($fixture,$state);$complete=true;echo 'PASS: single HTTP phase '.$phase.", native persisted cron/run/email/files/cleanup verified.\n";
};
(static function($core){require $core.'/wp-cron.php';})($state['core']);
throw new RuntimeException('Native wp-cron unexpectedly returned without shutdown.');
