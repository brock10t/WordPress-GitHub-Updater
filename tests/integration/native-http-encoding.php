<?php
/** Container-only bundled Requests regression; no network, WordPress DB or server. */
$core=isset($argv[1])?realpath($argv[1]):false;
if('1'!==getenv('TEN_T_RUNTIME_MATRIX')||!$core||!str_starts_with($core,'/workspace/cores/')){exit(2);}
if(!isset($argv[2])){
 $path=tempnam(sys_get_temp_dir(),'10t-encoding-');
 try{
  file_put_contents($path,gzencode(str_repeat('A',32*1024*1024)));
  foreach(array('control','gzip','duplicate','folded','rate','identity','throw')as$mode){
   $process=proc_open(array(PHP_BINARY,'-d','memory_limit=16M',__FILE__,$core,$mode,$path),array(1=>array('pipe','w'),2=>array('pipe','w')),$pipes);
   $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);
   if('control'===$mode){if(0===$status||!str_contains($err.$out,'Allowed memory size')){throw new RuntimeException('Native negative control did not reproduce parser expansion.');}}
   elseif(0!==$status||''!==$err||!str_contains($out,'PASS: encoding '.$mode)){throw new RuntimeException('Encoding regression failed: '.$mode.' '.$err.$out);}
  }
 }finally{unlink($path);}
 echo "PASS: native Requests negative control reproduces expansion; guarded gzip/duplicate/folded/rate responses stay within16MiB, preserve cooldown, identity and exception cleanup.\n";exit(0);
}
require $core.'/wp-includes/plugin.php';
require $core.'/wp-includes/class-wp-error.php';
require $core.'/wp-includes/Requests/src/Autoload.php';WpOrg\Requests\Autoload::register();
require $core.'/wp-includes/class-wp-http-requests-hooks.php';
define('ABSPATH',$core.'/');
function is_wp_error($value){return $value instanceof WP_Error;}
function __($text,$domain=null){return $text;}
function wp_remote_retrieve_response_code($r){return $r['response']['code'];}
function wp_remote_retrieve_header($r,$name){return $r['headers'][$name]??'';}
function wp_remote_retrieve_body($r){return $r['body'];}
class Encoding_Transport implements WpOrg\Requests\Transport{
 public function request($url,$headers=array(),$data=array(),$options=array()){return $GLOBALS['encoding_raw'];}
 public function request_multiple($requests,$options){throw new RuntimeException('No parallel requests.');}
 public static function test($capabilities=array()){return true;}
}
function wp_safe_remote_get($url,$args){
 if('throw'===$GLOBALS['encoding_mode']){throw new RuntimeException('expected exception');}
 if(!empty($GLOBALS['encoding_guard_check'])){
  $other=$GLOBALS['encoding_raw'];$saved=$other;do_action_ref_array('requests-requests.before_parse',array(&$other,'https://unrelated.invalid/'));if($saved!==$other){throw new RuntimeException('Guard touched unrelated request.');}
 }
 $options=array('transport'=>new Encoding_Transport(),'hooks'=>new WP_HTTP_Requests_Hooks($url,$args),'max_bytes'=>$args['limit_response_size'],'follow_redirects'=>false);
 $r=WpOrg\Requests\Requests::request($url,array(),array(),'GET',$options);
 return array('response'=>array('code'=>$r->status_code),'headers'=>$r->headers,'body'=>$r->body);
}
$mode=$argv[2];$GLOBALS['encoding_mode']=$mode;$status='rate'===$mode?429:200;
$encoding=match($mode){'duplicate'=>"Content-Encoding: identity\r\nContent-Encoding: gzip",'folded'=>"Content-Encoding:\r\n\tgzip",'identity'=>"Content-Encoding: identity",default=>"Content-Encoding: gzip"};
$body='identity'===$mode?'[{}]':file_get_contents($argv[3]);
$GLOBALS['encoding_raw']='HTTP/1.1 '.$status." OK\r\nContent-Type: application/json\r\nRetry-After: 120\r\n".$encoding."\r\n\r\n".$body;
if('control'===$mode){wp_safe_remote_get('https://api.github.com/repos/owner/repository',array('limit_response_size'=>1048577));throw new RuntimeException('Unexpected successful control.');}
require dirname(__DIR__,2).'/includes/github/class-repository.php';require dirname(__DIR__,2).'/includes/github/class-api-client.php';
$GLOBALS['encoding_guard_check']=true;
try{$result=(new TenT\GitHubUpdater\GitHub\Api_Client())->get_releases_page(TenT\GitHubUpdater\GitHub\Repository::from_url('https://github.com/owner/repository'));if('throw'===$mode){throw new RuntimeException('Expected transport exception absent.');}}
catch(RuntimeException $e){if('throw'!==$mode||'expected exception'!==$e->getMessage()){throw $e;}}
if(has_filter('requests-requests.before_parse')){throw new RuntimeException('Scoped HTTP guard leaked.');}
if('identity'===$mode){if(!is_array($result)){throw new RuntimeException('Identity response rejected.');}}
elseif('throw'!==$mode){$expected='rate'===$mode?'github_updater_api_rate_limited':'github_updater_api_invalid_response';if(!is_wp_error($result)||$expected!==$result->get_error_code()||('rate'===$mode&&120!==$result->get_error_data()['retry_after'])){throw new RuntimeException('Wrong native response classification.');}}
echo 'PASS: encoding '.$mode."\n";
