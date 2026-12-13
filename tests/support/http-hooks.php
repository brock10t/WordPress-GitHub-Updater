<?php
/** Minimal request-scoped HTTP hook doubles; offer hooks remain forbidden here. */
if(!function_exists('add_filter')){
 function add_filter($hook,$callback,$priority=10,$accepted=1){if('requests-requests.before_parse'!==$hook){throw new RuntimeException('Unexpected HTTP-test hook.');}$GLOBALS['http_test_hooks'][$hook][$priority][]=$callback;}
}
if(!function_exists('remove_filter')){
 function remove_filter($hook,$callback,$priority=10){if('requests-requests.before_parse'!==$hook){throw new RuntimeException('Unexpected HTTP-test removal.');}foreach($GLOBALS['http_test_hooks'][$hook][$priority]??array()as$i=>$entry){if($entry===$callback){unset($GLOBALS['http_test_hooks'][$hook][$priority][$i]);}}unset($GLOBALS['hooks'][$hook]);}
}
