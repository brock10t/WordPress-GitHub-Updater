<?php
/** Review binding model over actual metadata/package discovery. @package TenTGitHubUpdater */
namespace TenT\GitHubUpdater\Installation {
	function time(): int { return $GLOBALS['review_now']; }
}
namespace {
	use TenT\GitHubUpdater\Installation\Review_Record;
	require __DIR__ . '/support/install-package-environment.php';
	require dirname( __DIR__ ) . '/includes/installation/class-review-record.php';
	function get_current_user_id() { return $GLOBALS['review_user']; }
	function wp_get_session_token() { return $GLOBALS['review_session']; }
	function wp_salt( $scheme ) { return 'fixture-only-auth-salt'; }
	function is_multisite() { return $GLOBALS['review_network']; }
	function get_current_blog_id() { return $GLOBALS['review_blog']; }
	function get_current_network_id() { return $GLOBALS['review_network_id']; }
	$review_now = 1800000000; $review_user = 7; $review_session = 'fixture-session-secret'; $review_network = false; $review_blog = 2; $review_network_id = 4;
	try {
		$package = discover_package( array( $main ) );
		$hash = hash_file( 'sha256', $temporary );
		$record = Review_Record::issue( $release, $package, $hash );
		assert_zip( $record instanceof Review_Record && $record->is_current() && $record->matches_token( $record->token ), 'Issue binds current actor and random token' );
		$data = $record->to_array(); $plain = json_encode( $data );
		assert_zip( ! str_contains( $plain, $record->token ) && ! str_contains( $plain, $review_session ) && ! str_contains( $plain, $temporary ), 'Persistence contains no raw token/session/local path' );
		$restored = Review_Record::from_array( $data );
		assert_zip( $restored instanceof Review_Record && null === $restored->token && $restored->matches_token( $record->token ) && $restored->matches( $release, $package, $hash ), 'Plain roundtrip restores binding without recovering token' );
		$reordered = $data; $reordered['identity'] = array_reverse( $data['identity'], true ); $reordered['identity']['registration'] = array_reverse( $data['identity']['registration'], true ); $reordered['identity']['asset'] = array_reverse( $data['identity']['asset'], true );
		assert_zip( Review_Record::from_array( $reordered )->matches( $release, $package, $hash ), 'Map key ordering is not an identity change' );
		$second = Review_Record::issue( $release, $package, $hash );
		assert_zip( $second->token !== $record->token && ! $record->matches_token( $second->token ) && ! $record->matches_token( 'bad' ), 'Independent tokens cannot replay another review identity' );
		assert_zip( ! $record->matches( $release, $package, str_repeat( 'a', 64 ) ), 'Changed actual ZIP digest cannot match' );
		foreach ( array( 'review_user', 'review_session', 'review_blog' ) as $variable ) {
			$old_value = $GLOBALS[$variable]; $GLOBALS[$variable] = is_int( $old_value ) ? $old_value + 1 : 'different-session';
			assert_zip( ! $record->is_current(), 'Changed actor/session/site binding rejected' ); $GLOBALS[$variable] = $old_value;
		}
		$review_network = true;
		assert_zip( ! $record->is_current(), 'Network context cannot borrow site review' );
		$network_record = Review_Record::issue( $release, $package, $hash );
		$review_blog = 99; assert_zip( $network_record->is_current(), 'One network scope across blogs' );
		++$review_network_id; assert_zip( ! $network_record->is_current(), 'Different network rejected' ); --$review_network_id;
		$review_network = false; $review_blog = 2;
		$review_now += 899; assert_zip( $record->is_current(), 'Valid just before fifteen-minute expiry' );
		++$review_now; assert_zip( ! $record->is_current(), 'Expires exactly at deadline' );
		$review_now = 1799999999; assert_zip( ! $record->is_current(), 'Future issue time not current' ); $review_now = 1800000000;
		foreach ( array( 'schema_version', 'actor_id', 'session_hash', 'scope', 'issued_at', 'expires_at', 'token_hash', 'identity' ) as $field ) {
			$bad = $data; unset( $bad[$field] ); assert_zip( Review_Record::from_array( $bad ) instanceof WP_Error, 'Missing field rejected: ' . $field );
		}
		foreach ( array( array( 'schema_version' => 2 ), array( 'actor_id' => '7' ), array( 'scope' => 'site:02' ), array( 'issued_at' => PHP_INT_MAX ), array( 'expires_at' => $review_now + 901 ), array( 'extra' => 'untrusted' ) ) as $changes ) {
			assert_zip( Review_Record::from_array( array_replace( $data, $changes ) ) instanceof WP_Error, 'Bad schema/scalar/expiry/unknown fields rejected' );
		}
		foreach ( array( 'release_id', 'version', 'registration', 'asset', 'zip_sha256' ) as $field ) {
			$bad = $data; $bad['identity'][$field] = null;
			assert_zip( Review_Record::from_array( $bad ) instanceof WP_Error, 'Malformed nested identity rejected' );
		}
		$bad = $data; $bad['identity']['registration']['main_file'] = 'other.php';
		assert_zip( Review_Record::from_array( $bad ) instanceof WP_Error, 'Inconsistent registration fails safely without throwing' );
		$bad = $data; $bad['identity']['asset']['download_url'] .= '?untrusted=1';
		assert_zip( Review_Record::from_array( $bad ) instanceof WP_Error, 'Stored asset endpoint revalidated' );
		$renamed = $main; $renamed['name'] = 'fixture/renamed.php';
		$changed_package = discover_package( array( $renamed ) );
		assert_zip( ! $record->matches( $release, $changed_package, $hash ), 'Changed discovered basename rejected even with supplied old hash' );
		$changed = $data; $changed['identity']['release_id'] = 2;
		$changed_record = Review_Record::from_array( $changed );
		assert_zip( $changed_record instanceof Review_Record && ! $changed_record->matches( $release, $package, $hash ), 'Exact release ID participates in comparison' );
		$review_session = ''; assert_zip( Review_Record::issue( $release, $package, $hash ) instanceof WP_Error, 'Missing authenticated session rejected' ); $review_session = 'fixture-session-secret';
		$review_user = 0; assert_zip( Review_Record::issue( $release, $package, $hash ) instanceof WP_Error, 'Anonymous issue rejected' );
		echo "PASS: versioned review identity, hashed tokens/session binding, exact bytes, expiry/site/network scope and corrupt-record rejection; no storage/consumption/install authorization.\n";
	} finally { unlink( $temporary ); }
}
