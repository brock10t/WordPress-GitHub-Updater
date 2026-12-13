<?php
/** Validate and natively install the exact generic asset built from PUBLISHING.md. */
$core=isset($argv[1])?realpath($argv[1]):false;
if('1'!==getenv('TEN_T_RUNTIME_MATRIX')||!$core||!str_starts_with($core,'/workspace/cores/')){exit(2);}
function publishing_assert($ok,$message){if(!$ok){throw new RuntimeException($message);}}
$_SERVER['HTTP_HOST']='matrix.invalid';$_SERVER['SERVER_NAME']='matrix.invalid';$_SERVER['REQUEST_URI']='/wp-admin/plugins.php';$_SERVER['PHP_SELF']='/wp-admin/plugins.php';$_SERVER['REQUEST_METHOD']='POST';
define('WP_ADMIN',true);define('WP_DISABLE_FATAL_ERROR_HANDLER',true);
$GLOBALS['wp_filter']['pre_http_request'][10][]=array('function'=>static fn()=>new WP_Error('publishing_offline','No external publishing test HTTP.'),'accepted_args'=>0);
$GLOBALS['wp_filter']['pre_wp_mail'][10][]=array('function'=>static fn()=>true,'accepted_args'=>0);
require $core.'/wp-load.php';require_once ABSPATH.'wp-admin/includes/plugin.php';require_once ABSPATH.'wp-admin/includes/file.php';require_once ABSPATH.'wp-admin/includes/class-wp-upgrader.php';
wp_set_current_user(1);publishing_assert(!is_multisite()&&current_user_can('install_plugins')&&WP_Filesystem(),'Private single-site administrator/direct filesystem required.');
foreach(array('registry/class-registration.php','github/class-repository.php','registry/class-update-uri.php','github/class-release-tag.php','github/class-version-comparison.php','github/class-release-asset.php','github/class-api-client.php','github/class-stable-releases.php','installation/class-release-discovery.php','packages/class-archive-manifest.php','packages/class-zip-inspector.php','packages/class-zip-contents.php','packages/class-plugin-headers.php','packages/class-packaged-plugin.php','packages/class-staged-files.php','installation/class-package-discovery.php')as$file){require_once dirname(__DIR__,2).'/includes/'.$file;}
$zip='/workspace/publishing-example.zip';$repo=TenT\GitHubUpdater\GitHub\Repository::from_url('https://github.com/example/plugin-repository');$api='https://api.github.com/repos/example/plugin-repository';
$release=array('id'=>1,'draft'=>false,'prerelease'=>false,'published_at'=>'2026-12-13T12:00:00Z','tag_name'=>'v1.2.3','assets'=>array(array('id'=>10,'name'=>'example-plugin.zip','state'=>'uploaded','size'=>filesize($zip),'url'=>$api.'/releases/assets/10','browser_download_url'=>'https://github.com/example/plugin-repository/releases/download/v1.2.3/example-plugin.zip')));
$selected=TenT\GitHubUpdater\Installation\Release_Discovery::select(array($release),$repo);publishing_assert(!is_wp_error($selected),'Documented release metadata rejected.');
$package=TenT\GitHubUpdater\Installation\Package_Discovery::check($zip,$selected);publishing_assert(!is_wp_error($package),'Documented ZIP/full identity/runtime gates failed.');
publishing_assert('example-plugin/main.php'===$package->registration->plugin_basename&&'1.2.3'===$package->headers['Version'],'Discovered example identity differs from guide.');
$basename=$package->registration->plugin_basename;$target=WP_PLUGIN_DIR.'/example-plugin';publishing_assert(!file_exists($target)&&!is_link($target),'Example target already exists.');
$skin=new WP_Ajax_Upgrader_Skin();$installed=(new Plugin_Upgrader($skin))->install($zip);publishing_assert(true===$installed&&!$skin->get_errors()->has_errors()&&!is_plugin_active($basename),'Native example install failed or activated.');
publishing_assert(true===(new TenT\GitHubUpdater\Packages\Staged_Files())->check_installed($zip,$package->registration),'Native installed example bytes differ from documented ZIP.');
wp_clean_plugins_cache(false);$headers=get_plugins()[$basename]??array();publishing_assert('1.2.3'===($headers['Version']??null)&&$repo->url===($headers['UpdateURI']??null),'Native installed discovery/header mismatch.');
publishing_assert(!is_wp_error(activate_plugin($basename))&&is_plugin_active($basename),'Separate native example activation failed.');deactivate_plugins($basename);
publishing_assert(!is_plugin_active($basename)&&$GLOBALS['wp_filesystem']->delete($target,true)&&!file_exists($target)&&!file_exists(ABSPATH.'.maintenance'),'Example cleanup failed.');
echo 'PASS: documented publishing example passes release/unknown-main/ZIP/header/runtime gates, native exact-byte inactive installation and separate activation/cleanup; PHP '.PHP_VERSION.' / WordPress '.$GLOBALS['wp_version']."\n";
