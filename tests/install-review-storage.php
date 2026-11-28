<?php
/** Locked review lifecycle with real validated ZIP identity and options/DB doubles. @package TenTGitHubUpdater */
namespace TenT\GitHubUpdater\Installation { function time(): int { return $GLOBALS['store_now']; } }
namespace {
	use TenT\GitHubUpdater\Installation\Review_Storage;
	use TenT\GitHubUpdater\Installation\Review_Record;
	require __DIR__ . '/support/install-package-environment.php';
	foreach ( array( 'registry/class-option-storage.php', 'registry/class-registry-lock.php', 'installation/class-review-record.php', 'installation/class-review-storage.php' ) as $file ) { require dirname( __DIR__ ) . '/includes/' . $file; }
	define( 'DB_NAME', 'review-storage-tests' );
	require __DIR__ . '/support/class-lock-database-double.php';
	class Review_DB extends Lock_Database_Double {
		public function get_var( $sql ) { if ( str_contains( $sql, 'IS_USED_LOCK(' ) ) { return $this->locked ? '1' : '0'; } return parent::get_var( $sql ); }
	}
	$wpdb = new Review_DB(); $store_now = 1800000000; $store_user = 7; $store_session = 'fixture-session'; $store_network = false; $store_scope = 1;
	$bucket = array(); $writes = array(); $cache_refreshes = array(); $fail_write = false; $fail_delete = false; $lose_owner = false; $expire_on_delete = false;
	function get_current_user_id() { return $GLOBALS['store_user']; }
	function wp_get_session_token() { return $GLOBALS['store_session']; }
	function wp_salt( $scheme ) { return 'fixture-only-salt'; }
	function is_multisite() { return $GLOBALS['store_network']; }
	function get_current_blog_id() { return $GLOBALS['store_scope']; }
	function get_current_network_id() { return $GLOBALS['store_scope']; }
	function wp_cache_delete( $key, $group ) { $GLOBALS['cache_refreshes'][] = array( $key, $group ); }
	function store_key( $key ) { return ( is_multisite() ? 'network' : 'site' ) . ':' . $GLOBALS['store_scope'] . ':' . $key; }
	function get_option( $key, $default = false ) { return array_key_exists( store_key( $key ), $GLOBALS['bucket'] ) ? $GLOBALS['bucket'][store_key( $key )] : $default; }
	function get_site_option( $key, $default = false ) { return get_option( $key, $default ); }
	function update_option( $key, $data, $autoload ) {
		assert_zip( $GLOBALS['wpdb']->locked && false === $autoload, 'Non-autoloaded write only under lease' );
		$GLOBALS['writes'][] = $key;
		if ( $GLOBALS['fail_write'] ) { return false; }
		$GLOBALS['bucket'][store_key( $key )] = $data;
		if ( $GLOBALS['lose_owner'] ) { $GLOBALS['wpdb']->locked = false; }
		return true;
	}
	function update_site_option( $key, $data ) { return update_option( $key, $data, false ); }
	function delete_option( $key ) {
		assert_zip( $GLOBALS['wpdb']->locked, 'Delete only under lease' );
		if ( $GLOBALS['fail_delete'] ) { return false; }
		unset( $GLOBALS['bucket'][store_key( $key )] ); if ( $GLOBALS['expire_on_delete'] ) { $GLOBALS['store_now'] += 900; } return true;
	}
	function delete_site_option( $key ) { return delete_option( $key ); }
	function storage_error( $value, string $code ) { assert_zip( $value instanceof WP_Error && $value->code === $code, 'Expected ' . $code . ', got ' . ( $value instanceof WP_Error ? $value->code : 'record' ) ); }
	$storage = new Review_Storage();
	try {
		$package = discover_package( array( $main ) ); $hash = hash_file( 'sha256', $temporary );
		foreach ( array( false, true ) as $store_network ) {
			$bucket = array(); $store_scope = 1;
			storage_error( $storage->get(), 'github_updater_install_review_missing' );
			$first = $storage->issue( $release, $package, $hash );
			assert_zip( $first instanceof Review_Record && null === $storage->get()->token, 'Issue/restore strips raw token' );
			storage_error( $storage->consume( str_repeat( '0', 64 ) ), 'github_updater_install_review_token' );
			$second = $storage->issue( $release, $package, $hash );
			storage_error( $storage->consume( $first->token ), 'github_updater_install_review_token' );
			$store_session = 'other-session'; storage_error( $storage->consume( $second->token ), 'github_updater_install_review_binding' ); $store_session = 'fixture-session';
			++$store_scope; storage_error( $storage->get(), 'github_updater_install_review_missing' ); --$store_scope;
			++$store_user; storage_error( $storage->get(), 'github_updater_install_review_missing' ); --$store_user;
			$fail_delete = true; storage_error( $storage->consume( $second->token ), 'github_updater_install_review_delete' ); $fail_delete = false;
			assert_zip( $storage->consume( $second->token ) instanceof Review_Record, 'One verified delete returns consumed identity' );
			storage_error( $storage->consume( $second->token ), 'github_updater_install_review_missing' );
			$delayed = $storage->issue( $release, $package, $hash ); $expire_on_delete = true;
			storage_error( $storage->consume( $delayed->token ), 'github_updater_install_review_binding' ); $expire_on_delete = false;
			assert_zip( array() === $bucket, 'Expiry during deletion withholds already-consumed identity' );
			$expired = $storage->issue( $release, $package, $hash ); $store_now += 900;
			storage_error( $storage->consume( $expired->token ), 'github_updater_install_review_expired' ); assert_zip( array() === $bucket, 'Expiry lazily removes record' );
			$fail_write = true; storage_error( $storage->issue( $release, $package, $hash ), 'github_updater_install_review_write' ); $fail_write = false;
			$valid = $storage->issue( $release, $package, $hash ); $key = array_key_first( $bucket );
			foreach ( array( false, null, 'malformed', array( 'schema_version' => 99 ) ) as $bad ) {
				$bucket[$key] = $bad; $snapshot = serialize( $bucket );
				assert_zip( $storage->issue( $release, $package, $hash ) instanceof WP_Error && serialize( $bucket ) === $snapshot, 'Malformed storage preserved, not overwritten' );
			}
			$bucket = array();
			$wpdb->acquire = '0'; assert_zip( $storage->issue( $release, $package, $hash ) instanceof WP_Error && array() === $bucket, 'Busy lock cannot write' ); $wpdb->acquire = '1';
			$lease = new TenT\GitHubUpdater\Registry\Registry_Lock();
			assert_zip( $lease->run( fn() => $storage->get() ) instanceof WP_Error, 'Nested registry ownership rejected' );
			$valid = $storage->issue( $release, $package, $hash ); $wpdb->release = '0';
			assert_zip( $storage->consume( $valid->token ) instanceof WP_Error && array() === $bucket, 'Release failure withholds already-consumed record' ); $wpdb->release = '1';
			$lose_owner = true; assert_zip( $storage->issue( $release, $package, $hash ) instanceof WP_Error, 'Lost ownership cannot return issued token' ); $lose_owner = false; $bucket = array();
		}
		$store_user = 0; storage_error( $storage->get(), 'github_updater_install_review_binding' );
		assert_zip( ! $wpdb->locked && count( $cache_refreshes ) > 0, 'Lease release and cache refresh observed' );
		echo "PASS: locked single-use review storage, replacement/replay/expiry, actor/session/context separation, corrupt/write/delete/ownership failures and non-autoloaded options (network doubled).\n";
	} finally { unlink( $temporary ); }
}
