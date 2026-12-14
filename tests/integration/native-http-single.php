<?php
/** Container-only real single-site automatic-update HTTP health and recovery. */
function single_http_assert($ok,$message){if(!$ok){throw new RuntimeException($message);}}
function single_http_erase($path){if(is_link($path)||!is_dir($path)){if(file_exists($path)||is_link($path)){unlink($path);}return;}foreach(scandir($path)as$name){if('.'!==$name&&'..'!==$name){single_http_erase($path.'/'.$name);}}rmdir($path);}
function single_http_save($fixture,$state){file_put_contents($fixture.'/state.json',json_encode($state,JSON_THROW_ON_ERROR));}
if('--worker'!==($argv[1]??'')){
 $core=realpath($argv[1]??'');single_http_assert('1'===getenv('TEN_T_RUNTIME_MATRIX')&&is_string($core)&&str_starts_with($core,'/workspace/cores/')&&is_file($core.'/wp-config.php'),'Private runtime core required.');
 single_http_assert(!isset($argv[2])||'--frontend'===$argv[2],'Unknown single-site audit mode.');
 $id=bin2hex(random_bytes(6));$fixture='/tmp/10t-http-single-'.$id;mkdir($fixture,0700);foreach(array('core','content','content/plugins','temp')as$path){mkdir($fixture.'/'.$path,0700);}
 $state=array('frontend'=>(($argv[2]??'')==='--frontend'),'core'=>$core,'prefix'=>'10t_http_'.$id.'_','completed'=>array());single_http_save($fixture,$state);
 foreach(array('wp-admin','wp-includes','index.php')as$name){symlink($core.'/'.$name,$fixture.'/core/'.$name);}file_put_contents($fixture.'/core/wp-config.php','<?php require '.var_export($core.'/wp-config.php',true).';');file_put_contents($fixture.'/core/wp-settings.php','<?php $GLOBALS["single_original_prefix"]=$table_prefix;$table_prefix='.var_export($state['prefix'],true).';require '.var_export($core.'/wp-settings.php',true).';');
 $run=static function($phase)use($fixture){passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' --worker '.escapeshellarg($phase).' '.escapeshellarg($fixture),$status);$state=json_decode(file_get_contents($fixture.'/state.json'),true);return 0===$status&&!empty($state['completed'][$phase]);};
 $ok=false;$clean=false;try{$phases=array('install','register','healthy','fresh-healthy','reset-fatal','fatal','fresh-rollback-fatal','recovery-fatal','fresh-recovery-fatal','reset-transport','transport','fresh-rollback-transport','recovery-transport','fresh-recovery-transport');if($state['frontend']){$phases=array_merge($phases,array('reset-themefatal','themefatal','fresh-rollback-themefatal','recovery-themefatal','fresh-recovery-themefatal'));}$ok=true;foreach($phases as$phase){if(!$run($phase)){$ok=false;break;}}}finally{if(!$ok){foreach(array('errors.log','server-errors.log')as$name){if(is_file($fixture.'/'.$name)){fwrite(STDERR,substr(file_get_contents($fixture.'/'.$name),-5000));}}}$clean=$run('cleanup');if($clean){single_http_erase($fixture);}}
 exit($ok&&$clean?0:1);
}
$phase=$argv[2]??'';$fixture=$argv[3]??'';single_http_assert('1'===getenv('TEN_T_RUNTIME_MATRIX')&&preg_match('#\A/tmp/10t-http-single-([a-f0-9]{12})\z#',$fixture,$match)&&realpath($fixture)===$fixture,'Invalid private fixture.');$state=json_decode(file_get_contents($fixture.'/state.json'),true,512,JSON_THROW_ON_ERROR);single_http_assert($state['prefix']==='10t_http_'.$match[1].'_','Invalid fixture prefix.');
ini_set('error_log',$fixture.'/errors.log');$complete=false;register_shutdown_function(static function()use(&$complete,$phase){if(!$complete){fwrite(STDERR,'Single-site worker incomplete: '.$phase."\n");exit(1);}});
require dirname(__DIR__).'/support/single-http-bootstrap.php';
require dirname(__DIR__).'/support/single-http-cases.php';
$state['completed'][$phase]=true;single_http_save($fixture,$state);$complete=true;echo 'PASS: single HTTP phase '.$phase.", native files/SQL/code/cleanup verified.\n";
