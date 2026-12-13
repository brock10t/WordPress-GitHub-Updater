<?php
/**
 * Native active self replacement and fresh post-update bootstrap in a private tree.
 * Usage: php tests/integration/native-self-update.php /absolute/wp /absolute/wordpress-github-updater.zip v0.1.0 [failures|automatic|automatic-fatal|automatic-loopback|automatic-install-failure]
 * Uses real locks and one owned disposable SQL option; no source-site mutation.
 */
require_once dirname( __DIR__ ) . '/support/self-update-failures.php';
function self_assert( bool $ok, string $message ): void { if ( ! $ok ) { throw new RuntimeException( $message ); } }
function self_erase( string $path ): void {
 if ( is_link( $path ) || ! is_dir( $path ) ) { if ( file_exists( $path ) || is_link( $path ) ) { unlink( $path ); } return; }
 foreach ( scandir( $path ) as $name ) { if ( '.' !== $name && '..' !== $name ) { self_erase( $path . '/' . $name ); } } rmdir( $path );
}
function self_source_hash(): string {
 $root = dirname( __DIR__, 2 ); $files = array( $root . '/wordpress-github-updater.php' );
 foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) ) as $file ) { if ( $file->isFile() && 'php' === $file->getExtension() ) { $files[] = $file->getPathname(); } }
 sort( $files ); return hash( 'sha256', implode( '', array_map( 'hash_file_for_self_fixture', $files ) ) );
}
function hash_file_for_self_fixture( string $file ): string { return hash_file( 'sha256', $file ); }
function self_tree_hash( string $root ): string {
 $files=array();foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS))as$file){if($file->isFile()){$files[substr($file->getPathname(),strlen($root)+1)]=hash_file('sha256',$file->getPathname());}}
 ksort($files);return hash('sha256',serialize($files));
}
function self_worker( string $root, string $state_path, string $phase ): bool {
 $process = proc_open( array( PHP_BINARY, __FILE__, $root, '--worker', $state_path, $phase ), array( 1=>array( 'pipe', 'w' ), 2=>array( 'pipe', 'w' ) ), $pipes );
 self_assert( is_resource( $process ), 'Cannot start native self-update worker.' );
 $out = stream_get_contents( $pipes[1] ); $err = stream_get_contents( $pipes[2] ); fclose( $pipes[1] ); fclose( $pipes[2] );
 $status = proc_close( $process );
 if ( 0 !== $status || '' !== $err || ! str_contains( $out, 'PASS: phase ' . $phase . ' complete' ) ) {
  fwrite( STDERR, 'Self-update phase failed: ' . $phase . "\n" . $err ); return false;
 }
 echo $out; return true;
}
$root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
if ( false === $root || ! is_file( $root . '/wp-load.php' ) || ! is_file( $root . '/wp-config.php' ) || ! isset( $argv[2], $argv[3] ) ) {
 fwrite( STDERR, "Usage: php tests/integration/native-self-update.php /absolute/wp /absolute/wordpress-github-updater.zip v0.1.0 [failures|automatic|automatic-fatal|automatic-loopback|automatic-install-failure]\n" ); exit( 2 );
}
if ( '--worker' !== $argv[2] ) {
 $failures = 'failures' === ( $argv[4] ?? '' );
 $automatic_mode = $argv[4] ?? '';
 $automatic = in_array($automatic_mode,array('automatic','automatic-fatal','automatic-loopback','automatic-install-failure'),true);
 $rollback = $automatic && 'automatic' !== $automatic_mode;
 self_assert( ! isset( $argv[4] ) || $failures || $automatic, 'Optional mode must be failures or automatic.' );
 $asset = realpath( $argv[2] );
 self_assert( false !== $asset && 'wordpress-github-updater.zip' === basename( $asset ) && ! is_link( $argv[2] ), 'Expected the uploaded-asset ZIP.' );
 $id = bin2hex( random_bytes( 6 ) ); $fixture = sys_get_temp_dir() . '/10t-self-update-' . $id;
 mkdir( $fixture, 0700 );
 foreach ( array( '/core', '/content', '/content/plugins', '/content/languages', '/temp' ) as $dir ) { mkdir( $fixture . $dir ); }
 foreach ( array( 'wp-admin', 'wp-includes', 'wp-settings.php', 'index.php' ) as $entry ) { symlink( $root . '/' . $entry, $fixture . '/core/' . $entry ); }
 file_put_contents( $fixture . '/core/wp-config.php', '<?php require ' . var_export( $root . '/wp-config.php', true ) . ';' );
 self_assert( copy( $asset, $fixture . '/package.zip' ) && chmod( $fixture . '/package.zip', 0600 ), 'Cannot protect ZIP copy.' );
 $state_path = $fixture . '/state.json';
 file_put_contents( $state_path, json_encode( array( 'fixture'=>$fixture, 'key'=>'10t_self_update_' . $id, 'tag'=>$argv[3], 'owns_option'=>false, 'automatic'=>$automatic, 'automatic_mode'=>$automatic_mode, 'rollback'=>$rollback, 'source_hash'=>self_source_hash() ) ) ); chmod( $state_path, 0600 );
 $ok = false; $clean = false;
 try {
  $ok = self_worker( $root, $state_path, 'prepare' );
  if ( $ok && $failures ) {
   foreach ( array_keys( self_failure_cases() ) as $case ) { if ( ! self_worker( $root, $state_path, 'failure:' . $case ) ) { $ok = false; break; } }
   if ( $ok ) { $ok = self_worker( $root, $state_path, 'failure-fresh' ); }
  }
  if ( $ok ) { $ok = self_worker( $root, $state_path, 'upgrade' ); }
  if($ok&&$rollback){$ok=self_worker($root,$state_path,'fresh-rollback')&&self_worker($root,$state_path,'recovery');}
  if($ok){$ok=self_worker($root,$state_path,'fresh');}
 } finally {
  $clean = self_worker( $root, $state_path, 'cleanup' );
  $final_state = json_decode( file_get_contents( $state_path ), true );
  if ( ( $final_state['source_hash'] ?? null ) !== self_source_hash() ) { $clean = false; fwrite( STDERR, "Source checkout runtime hashes changed.\n" ); }
  if ( $clean ) { self_erase( $fixture ); } else { fwrite( STDERR, 'Cleanup incomplete; ownership manifest retained: ' . $state_path . "\n" ); }
 }
 exit( $ok && $clean ? 0 : 1 );
}
self_assert( isset( $argv[4] ) && ( in_array( $argv[4], array( 'prepare', 'upgrade', 'fresh', 'cleanup', 'failure-fresh', 'fresh-rollback', 'recovery' ), true ) || ( str_starts_with( $argv[4], 'failure:' ) && isset( self_failure_cases()[substr( $argv[4], 8 )] ) ) ), 'Unknown private worker phase.' );
$state_path = $argv[3]; $phase = $argv[4]; $state = json_decode( file_get_contents( $state_path ), true, 512, JSON_THROW_ON_ERROR );
$fixture = $state['fixture']; $key = $state['key'];
self_assert( realpath( $fixture ) === $fixture && dirname( $state_path ) === $fixture && 1 === preg_match( '/\A10t_self_update_[a-f0-9]{12}\z/', $key ), 'Invalid ownership manifest.' );
$basename = 'wordpress-github-updater/wordpress-github-updater.php'; $other = 'other/main.php';
$registry_name = 'wordpress_github_updater_registry';
$save = static function () use ( &$state, $state_path ): void { file_put_contents( $state_path, json_encode( $state, JSON_THROW_ON_ERROR ), LOCK_EX ); };
define( 'ABSPATH', $fixture . '/core/' ); define( 'WP_ADMIN', true ); define( 'WP_DISABLE_FATAL_ERROR_HANDLER', true );
define( 'WP_CONTENT_DIR', $fixture . '/content' ); define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'WP_LANG_DIR', WP_CONTENT_DIR . '/languages' ); define( 'WP_TEMP_DIR', $fixture . '/temp' ); define( 'FS_METHOD', 'direct' ); define( 'DISABLE_WP_CRON', true );
$pre = static function ( string $hook, callable $callback, int $args = 0 ): void { $GLOBALS['wp_filter'][$hook][10][] = array( 'function'=>$callback, 'accepted_args'=>$args ); };
$pre( 'pre_option_active_plugins', static fn() => ( in_array( $phase, array( 'upgrade', 'fresh', 'failure-fresh', 'fresh-rollback', 'recovery' ), true ) || str_starts_with( $phase, 'failure:' ) ) ? array( $basename, $other ) : array() );
$pre( 'pre_option_auto_update_plugins', static fn() => array( $basename, $other ) );
$pre( 'pre_option_' . $registry_name, static fn() => get_option( $key, false ) );
$pre( 'pre_option_cron', static fn() => array( 'version'=>2, ( time() + 3600 )=>array( 'wp_delete_temp_updater_backups'=>array( md5( serialize( array() ) )=>array( 'schedule'=>'weekly', 'args'=>array(), 'interval'=>604800 ) ) ) ) );
foreach ( array( 'active_plugins', 'auto_update_plugins', $registry_name ) as $name ) {
 $pre( 'pre_update_option_' . $name, static function () { throw new RuntimeException( 'Attempted canonical registry/activation/auto-update write.' ); } );
}
$pre( 'pre_update_option_cron', static fn( $new, $old ) => $old, 2 );
$pre( 'pre_update_option_auto_plugin_theme_update_emails', static fn( $new, $old ) => $old, 2 );
$pre( 'pre_http_request', static function ( $pre, $args, $url ) {
 if ( isset( $GLOBALS['self_fixture_http'] ) ) { return ( $GLOBALS['self_fixture_http'] )( $pre, $args, $url ); }
 throw new RuntimeException( 'Unexpected bootstrap/cleanup HTTP.' );
}, 3 );
require $root . '/wp-load.php';
self_assert( ! is_multisite() && ! wp_using_ext_object_cache(), 'Fixture requires a standard single-site/default nonpersistent object cache.' );
wp_using_ext_object_cache( true ); wp_installing( false );
require_once ABSPATH . 'wp-admin/includes/plugin.php'; require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/update.php'; require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
self_assert( WP_Filesystem(), 'Private direct filesystem unavailable.' );
set_error_handler( static function ( $severity, $message, $file, $line ) { if ( ! ( error_reporting() & $severity ) ) { return false; } throw new ErrorException( $message, 0, $severity, $file, $line ); } );
global $wpdb;
$actual = static fn() => hash( 'sha256', serialize( $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name IN (%s,%s,%s,%s,%s) ORDER BY option_name", $registry_name, 'active_plugins', 'auto_update_plugins', 'cron', 'auto_plugin_theme_update_emails' ), ARRAY_A ) ) );
$raw_registry = static fn() => $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name=%s", $key ) );
$zip = $fixture . '/package.zip';
if ( 'prepare' === $phase ) {
 $state['actual'] = $actual(); $save();
 foreach ( array( 'registry/class-self-registration.php', 'registry/class-update-uri.php', 'github/class-repository.php', 'github/class-release-tag.php', 'github/class-version-comparison.php', 'packages/class-archive-manifest.php', 'packages/class-zip-inspector.php', 'packages/class-zip-contents.php', 'packages/class-plugin-headers.php', 'packages/class-packaged-plugin.php', 'packages/class-staged-files.php' ) as $file ) { require_once dirname( __DIR__, 2 ) . '/includes/' . $file; }
 $identity = TenT\GitHubUpdater\Registry\Self_Registration::get();
 $headers = ( new TenT\GitHubUpdater\Packages\Packaged_Plugin() )->check( $zip, $identity, $state['tag'] );
 self_assert( ! $headers instanceof WP_Error, 'Target package failed production gates.' );
 $unpacked = unzip_file( $zip, WP_PLUGIN_DIR ); self_assert( true === $unpacked, 'Private baseline extraction failed.' );
 $matched = ( new TenT\GitHubUpdater\Packages\Staged_Files() )->check_installed( $zip, $identity );
 self_assert( true === $matched, 'Baseline extraction differs from package: ' . ( $matched instanceof WP_Error ? $matched->get_error_code() : 'unknown' ) );
 self_assert( 1 === TenT\GitHubUpdater\GitHub\Version_Comparison::compare( $state['tag'], '0.0.9' ), 'Target must be newer than the synthetic 0.0.9 baseline.' );
 $main = WP_PLUGIN_DIR . '/' . $basename;
 $old = preg_replace( '/^ \* Version: [^\r\n]+$/m', ' * Version: 0.0.9', file_get_contents( $main ), -1, $count );
 self_assert( 1 === $count && false !== file_put_contents( $main, $old . "\n\$GLOBALS['self_baseline_fixture_booted'] = true;\n" ), 'Cannot set private baseline header.' );
 file_put_contents( WP_PLUGIN_DIR . '/wordpress-github-updater/includes/obsolete-fixture.php', '<?php /* obsolete private baseline file */' );
 mkdir( WP_PLUGIN_DIR . '/other' ); file_put_contents( WP_PLUGIN_DIR . '/' . $other, "<?php\n/*\nPlugin Name: Other fixture\nVersion: 1.0\nUpdate URI: https://github.com/owner/other\n*/\n" );
 $ordinary = new TenT\GitHubUpdater\Registry\Registration( $other, 'owner', 'other' );
 $envelope = array( 'schema_version'=>1, 'registrations'=>array( $other=>$ordinary->to_array() ) );
 self_assert( add_option( $key, $envelope, '', false ), 'Disposable SQL option collision.' );
 $state['baseline_hash'] = self_tree_hash( WP_PLUGIN_DIR . '/wordpress-github-updater' );
 $state['owns_option'] = true; $state['version'] = $headers['Version']; $state['registry_raw'] = $raw_registry(); $state['other_hash'] = hash_file( 'sha256', WP_PLUGIN_DIR . '/' . $other ); $save();
 self_assert( $state['actual'] === $actual(), 'Preparation changed source-site options.' );
 echo "PASS: protected complete target ZIP validated; private 0.0.9 baseline and unrelated SQL registration prepared.\n";
} elseif ( 'cleanup' === $phase ) {
 self_assert( ! isset( $state['actual'] ) || $state['actual'] === $actual(), 'Original SQL state changed; retain ownership manifest.' );
 if ( $state['owns_option'] ) { self_assert( delete_option( $key ) && null === $raw_registry(), 'Private SQL option cleanup failed.' ); }
 echo "PASS: private SQL option removed; original registry/activation/auto-update/cron/email options unchanged.\n";
} else {
 self_assert( class_exists( 'TenT\\GitHubUpdater\\Plugin', false ) && str_starts_with( ( new ReflectionClass( 'TenT\\GitHubUpdater\\Plugin' ) )->getFileName(), WP_PLUGIN_DIR . '/' ), 'Fresh bootstrap did not load isolated updater code.' );
 self_assert( $state['registry_raw'] === $raw_registry(), 'Private registration changed across requests.' );
 $package_requests = 0; $metadata_requests = 0; $health_requests = 0; $automatic = !empty($state['automatic']); $fault='upgrade'===$phase?($state['automatic_mode']??''):'';
 $failure_case = str_starts_with( $phase, 'failure:' ) ? substr( $phase, 8 ) : '';
 $http_profile = 'forced_refresh_failure' === $failure_case ? '' : $failure_case;
 $package_body = self_failure_package( $http_profile, $zip, $state['version'] );
 $api = 'https://api.github.com/repos/brock10t/wordpress-github-updater';
 $release = array( 'id'=>1, 'tag_name'=>$state['tag'], 'draft'=>false, 'prerelease'=>false, 'published_at'=>'2026-11-29T12:00:00Z', 'assets'=>array( array( 'id'=>10, 'name'=>'wordpress-github-updater.zip', 'state'=>'uploaded', 'size'=>strlen( $package_body ), 'url'=>$api . '/releases/assets/10', 'browser_download_url'=>'https://github.com/brock10t/wordpress-github-updater/releases/download/' . $state['tag'] . '/wordpress-github-updater.zip' ) ) );
 $release = self_failure_release( $http_profile, $release );
 $GLOBALS['self_fixture_http'] = static function ( $pre, $args, $url ) use ( $api, $release, $package_body, &$package_requests, &$metadata_requests, &$http_profile, &$health_requests, $automatic, $fault ) {
  parse_str(parse_url($url,PHP_URL_QUERY)??'', $scrape);
  if(isset($scrape['wp_scrape_key'])){
   self_assert($automatic&&is_file(ABSPATH.'.maintenance')&&is_file(WP_CONTENT_DIR.'/upgrade-temp-backup/plugins/wordpress-github-updater/wordpress-github-updater.php'),'Automatic self health lost maintenance/backup.');
   ($GLOBALS['self_automatic_owns'])();++$health_requests;$scrape_key=$scrape['wp_scrape_key'];
   if('automatic-loopback'===$fault){return new WP_Error('fixture_loopback','Injected self health transport failure.');}
   $health='automatic-fatal'===$fault?wp_json_encode(array('type'=>E_ERROR,'message'=>'Injected self fatal response.')):'true';
   return self_failure_response("###### wp_scraping_result_start:$scrape_key ######$health###### wp_scraping_result_end:$scrape_key ######");
  }
  if ( $url === $api . '/releases/assets/10' && ! empty( $args['stream'] ) ) { ++$package_requests; self_assert( str_starts_with( $args['filename'], WP_TEMP_DIR . '/' ), 'Download escaped private temp directory.' ); if ( 'download_not_found' === $http_profile ) { return self_failure_response( array(), 404 ); }
   if ( 'download_redirect' === $http_profile ) { return self_failure_response( '', 302, array( 'location'=>'https://evil.example/REMOTE_SECRET.zip' ) ); }
   file_put_contents( $args['filename'], $package_body ); return array( 'response'=>array( 'code'=>200 ), 'headers'=>array(), 'body'=>'' ); }
  if ( str_starts_with( $url, $api ) ) { ++$metadata_requests; }
  $override = self_failure_http( $http_profile, $url, $api ); if ( null !== $override ) { return $override; }
  if ( $url === $api ) { $data = array( 'full_name'=>'brock10t/WordPress-GitHub-Updater', 'private'=>false ); }
  elseif ( in_array( $url, array( $api . '/releases?per_page=100&page=1', $api . '/releases?per_page=100&page=2' ), true ) ) { $data = str_ends_with( $url, 'page=1' ) && 'no_releases' !== $http_profile ? array( $release ) : array(); }
  elseif ( 'https://api.github.com/repos/owner/other' === $url ) { $data = array( 'full_name'=>'owner/other', 'private'=>false ); }
  elseif ( in_array( $url, array( 'https://api.github.com/repos/owner/other/releases?per_page=100&page=1', 'https://api.github.com/repos/owner/other/releases?per_page=100&page=2' ), true ) ) { $data = array(); }
  elseif ( 'api.wordpress.org' === parse_url( $url, PHP_URL_HOST ) && in_array( parse_url( $url, PHP_URL_PATH ), array( '/plugins/update-check/1.1/', '/core/version-check/1.7/', '/themes/update-check/1.1/' ), true ) ) { $data = array( 'offers'=>array(), 'plugins'=>array(), 'themes'=>array(), 'no_update'=>array(), 'translations'=>array() ); }
  else { throw new RuntimeException( 'Unexpected self-update HTTP endpoint.' ); }
  return array( 'response'=>array( 'code'=>200 ), 'headers'=>array( 'content-type'=>'application/json' ), 'body'=>wp_json_encode( $data ) );
 };
 if ( '' !== $failure_case ) {
  self_failure_run( $failure_case, $state, $basename, $zip, $package_requests, $metadata_requests, $http_profile );
 } elseif ( 'failure-fresh' === $phase ) {
  self_assert( $state['baseline_hash'] === self_tree_hash( WP_PLUGIN_DIR . '/wordpress-github-updater' ) && true === ( $GLOBALS['self_baseline_fixture_booted'] ?? null ) && is_plugin_active( $basename ) && has_filter( 'upgrader_pre_download' ), 'Fresh request did not preserve/load failed-check baseline.' );
  wp_update_plugins( array( 'self_failure_recovered'=>true ) ); $updates = get_site_transient( 'update_plugins' );
  self_assert( ( $updates->response[$basename]->new_version ?? null ) === $state['version'] && 0 === $package_requests, 'Fresh healthy metadata did not recover an eligible self offer.' );
  echo "PASS: fresh request after failures boots unchanged active updater and recovers native self offer without package download.\n";
 } elseif ( 'fresh-rollback' === $phase ) {
  self_assert('0.0.9'===get_plugins()[$basename]['Version']&&true===($GLOBALS['self_baseline_fixture_booted']??null)&&$state['baseline_hash']===self_tree_hash(WP_PLUGIN_DIR.'/wordpress-github-updater'),'Fresh rollback bootstrap did not restore exact baseline code/obsolete file.');
  self_assert(has_filter('upgrader_pre_download')&&has_filter('update_plugins_github.com')&&has_action('admin_menu'),'Fresh rollback baseline hooks missing.');
  wp_update_plugins(array('self_rollback_fresh'=>true));$updates=get_site_transient('update_plugins');self_assert(($updates->response[$basename]->new_version??null)===$state['version']&&0===$package_requests,'Restored baseline did not recover healthy native offer.');
  echo "PASS: fresh automatic rollback loads exact baseline, retains active hooks/choices/registry and recovers healthy self offer without download.\n";
 } elseif ( in_array($phase,array('upgrade','recovery'),true) ) {
  self_assert( '0.0.9' === get_plugins()[$basename]['Version'] && true === ( $GLOBALS['self_baseline_fixture_booted'] ?? null ) && is_file( WP_PLUGIN_DIR . '/wordpress-github-updater/includes/obsolete-fixture.php' ), 'Baseline version/marker/obsolete file was not loaded.' );
  wp_update_plugins( array( 'self_fixture'=>true ) ); $updates = get_site_transient( 'update_plugins' ); $offer = $updates->response[$basename] ?? null;
  self_assert( is_object( $offer ) && $offer->new_version === $state['version'] && $offer->package === $api . '/releases/assets/10', 'Native core did not compose built-in self offer.' );
  $names = array( '10t-gu-upgrade:' . substr( hash( 'sha256', realpath( WP_PLUGIN_DIR ) ), 0, 48 ), '10t-gu:' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->options . ':0:wordpress_github_updater_registry' ), 0, 56 ) );
  $owns = static function () use ( $wpdb, $names ): void { foreach ( $names as $name ) { self_assert( '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $name ) ), 'Self replacement lost physical/registry ownership.' ); } };
  $pre_install = static function ( $value ) use ( $owns ) { $owns(); return $value; }; add_filter( 'upgrader_pre_install', $pre_install, -999 );
  $backup_checked = false;
  $backup = static function () use ( $owns, &$backup_checked ): void { if ( ! $backup_checked ) { $owns(); $backup_checked = true; } }; add_action( 'shutdown', $backup, 101 );
  $expected_failure=!empty($state['rollback'])&&'upgrade'===$phase;
  $injected=null;if($expected_failure&&'automatic-install-failure'===$fault){$injected=static fn()=>new WP_Error('self_fixture_post_error','Injected self post-install failure.');add_filter('upgrader_post_install',$injected,99);}
  if($automatic){
   $GLOBALS['self_automatic_owns']=$owns;
   $optout=static fn()=>array($other);add_filter('pre_option_auto_update_plugins',$optout,20);
   $auto=new WP_Automatic_Updater();self_assert(!$auto->should_update('plugin',$offer,WP_PLUGIN_DIR)&&false===$auto->update('plugin',$offer)&&0===$package_requests,'Automatic self opt-out bypassed.');remove_filter('pre_option_auto_update_plugins',$optout,20);
   $auto=new WP_Automatic_Updater();self_assert($auto->should_update('plugin',$offer,WP_PLUGIN_DIR),'Explicit automatic self eligibility failed.');$result=$auto->update('plugin',$offer);
  }else{$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() ); $result = $upgrader->upgrade( $basename );}
  if($injected){remove_filter('upgrader_post_install',$injected,99);}
  self_assert($health_requests===($automatic&&'automatic-install-failure'!==$fault?1:0),'Automatic self health request count wrong.');
  if($expected_failure){self_assert($result instanceof WP_Error&&in_array('automatic-install-failure'===$fault?'self_fixture_post_error':'plugin_update_fatal_error_rollback_successful',$result->get_error_codes(),true),'Expected automatic self rollback result missing.');}
  self_assert( ($expected_failure?$result instanceof WP_Error:true===$result) && 1 === $package_requests, 'Native self replacement failed: ' . ( $result instanceof WP_Error ? $result->get_error_code() : 'unexpected result' ) );
  do_action( 'shutdown' ); remove_action( 'shutdown', $backup, 101 ); remove_filter( 'upgrader_pre_install', $pre_install, -999 );
  self_assert( $backup_checked, 'Deferred native backup phase was not verified.' );
  foreach ( $names as $name ) { self_assert( null === $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)', $name ) ), 'Self-update lock leaked.' ); }
  self_assert( ! file_exists( ABSPATH . '.maintenance' ) && ! file_exists( WP_CONTENT_DIR . '/upgrade-temp-backup/plugins/wordpress-github-updater' ) && ! glob( WP_TEMP_DIR . '/*' ), 'Native self-update temporary/backup cleanup incomplete.' );
  if($expected_failure){
   self_assert($state['baseline_hash']===self_tree_hash(WP_PLUGIN_DIR.'/wordpress-github-updater'),'Native automatic self rollback failed exact complete baseline restoration.');
   echo 'PASS: automatic self rollback '.$fault.' restores complete baseline with preserved registry/choices and native lock/backup/maintenance/temp cleanup.'."\n";
  }else{
  self_assert( true === ( new TenT\GitHubUpdater\Packages\Staged_Files() )->check_installed( $zip, TenT\GitHubUpdater\Registry\Self_Registration::get() ), 'Installed self files do not exactly match target ZIP.' );
  echo "PASS: " . ($automatic?"automatic eligible self replacement with opt-out and mocked health verified; ":"") . "native wp_update_plugins offer and active Plugin_Upgrader self replacement 0.0.9 to " . $state['version'] . "; complete installed bytes, retained backup ownership and cleanup verified.\n";
  }
 } else {
  self_assert( ! isset( $GLOBALS['self_baseline_fixture_booted'] ) && ! file_exists( WP_PLUGIN_DIR . '/wordpress-github-updater/includes/obsolete-fixture.php' ), 'Fresh request executed baseline code or retained an obsolete file.' );
  self_assert( $state['version'] === get_plugins()[$basename]['Version'] && has_filter( 'upgrader_pre_download' ) && has_filter( 'update_plugins_github.com' ) && has_action( 'admin_menu' ), 'Replacement did not load correctly on fresh bootstrap.' );
  wp_update_plugins( array( 'self_fixture_fresh'=>true ) ); $updates = get_site_transient( 'update_plugins' );
  self_assert( ! isset( $updates->response[$basename] ) && ( $updates->no_update[$basename]->new_version ?? null ) === $state['version'] && 0 === $package_requests, 'Fresh updated plugin did not report no update without another download.' );
  $records = ( new TenT\GitHubUpdater\Registry\Registry() )->all();
  self_assert( is_array( $records ) && array_keys( $records ) === array( $other ) && ! isset( $records[$basename] ), 'Fresh registry lost unrelated registration or persisted self.' );
  self_assert( ( new TenT\GitHubUpdater\Registry\Managed_Plugins() )->get( $basename ) instanceof TenT\GitHubUpdater\Registry\Registration, 'Fresh built-in self identity unavailable.' );
  echo "PASS: fresh replacement bootstrap loads coordinator/admin/update/guard hooks, preserves unrelated SQL registry with no self entry and reports native no_update.\n";
 }
 self_assert( $state['actual'] === $actual() && $state['registry_raw'] === $raw_registry() && $state['other_hash'] === hash_file( 'sha256', WP_PLUGIN_DIR . '/' . $other ) && get_option( 'active_plugins' ) === array( $basename, $other ) && get_option( 'auto_update_plugins' ) === array( $basename, $other ), 'Registry/source-site/activation/auto choices changed.' );
}
echo 'PASS: phase ' . $phase . " complete\n";
