<?php
/** Registry-owned completion under physical+registry scopes; no native install approval. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Registry\Registry;
use TenT\GitHubUpdater\Updates\Upgrade_Lock;
require __DIR__ . '/support/handoff-environment.php';
function plugin_basename( $path ) { return basename( dirname( $path ) ) . '/' . basename( $path ); }
$registry = new Registry(); $tree = new Upgrade_Lock();
rename( $root . '/fixture', $root . '/baseline' );
function coordination_reset(): void {
	$GLOBALS['options'] = array(); $GLOBALS['plugins'] = array(); $GLOBALS['handoff_permissions'] = array();
	$GLOBALS['wpdb']->held = array(); $GLOBALS['wpdb']->acquire = '1'; $GLOBALS['wpdb']->release = '1';
}
function simulated_copy(): void {
	global $root, $record;
	if ( ! is_dir( $root . '/fixture' ) ) { mkdir( $root . '/fixture' ); }
	file_put_contents( $root . '/fixture/main.php', $GLOBALS['source'] );
	$GLOBALS['plugins'][$record->plugin_basename] = array( 'Name' => 'Fixture', 'Version' => '1.2', 'UpdateURI' => $record->repository_url );
}
function remove_simulated_copy(): void {
	global $root;
	if ( is_file( $root . '/fixture/main.php' ) ) { unlink( $root . '/fixture/main.php' ); }
	if ( is_dir( $root . '/fixture' ) ) { rmdir( $root . '/fixture' ); }
}
function coordinated( callable $operation ) {
	global $registry, $record, $tree;
	return $tree->run( fn() => $registry->with_installation( $record, 'v1.2', $tree, $operation ) );
}
try {
	coordination_reset();
	$called = false;
	assert_zip( $registry->with_installation( $record, 'v1.2', $tree, function () use ( &$called ) { $called = true; } ) instanceof WP_Error && ! $called, 'Unowned physical lease cannot enter callback' );
	$handoff_permissions['install_plugins'] = false;
	assert_zip( coordinated( fn() => true ) instanceof WP_Error && array() === $options, 'Install capability required before mutation' ); $handoff_permissions = array();
	$escaped_complete = null; $escaped_state = null;
	$result = coordinated( function ( $complete, $state ) use ( &$escaped_complete, &$escaped_state, $registry ) {
		assert_zip( count( $GLOBALS['wpdb']->held ) === 2 && 'absent' === $state(), 'Physical and registry scopes retained with absent state' );
		$escaped_complete = $complete; $escaped_state = $state;
		assert_zip( $registry->remove( 'absent/main.php' ) instanceof WP_Error, 'Other public mutation cannot nest this lease' );
		simulated_copy(); $saved = $complete();
		assert_zip( $saved instanceof TenT\GitHubUpdater\Registry\Registration && 'registered' === $state(), 'Strict completion runs without nested lock acquisition' );
		assert_zip( $complete() instanceof WP_Error, 'Completion is one attempt only' );
		return 'completed';
	} );
	assert_zip( 'completed' === $result && array() === $wpdb->held, 'Successful scope releases both leases' );
	assert_zip( $escaped_complete() instanceof WP_Error && 'uncertain' === $escaped_state(), 'Escaped callbacks cannot commit or authorize cleanup' ); remove_simulated_copy();

	foreach ( array( 'missing-header', 'wrong-version', 'verify-failure', 'permission-loss', 'ownership-loss', 'no-completion' ) as $mode ) {
		coordination_reset();
		$result = coordinated( function ( $complete, $state ) use ( $mode ) {
			simulated_copy();
			if ( 'missing-header' === $mode ) { $GLOBALS['plugins']['fixture/main.php']['UpdateURI'] = ''; }
			if ( 'wrong-version' === $mode ) { $GLOBALS['plugins']['fixture/main.php']['Version'] = '1.3'; }
			if ( 'permission-loss' === $mode ) { $GLOBALS['handoff_permissions']['update_plugins'] = false; }
			if ( 'ownership-loss' === $mode ) { $GLOBALS['wpdb']->held = array(); }
			if ( 'no-completion' === $mode ) { return true; }
			if ( 'verify-failure' === $mode ) { assert_zip( 'absent' === $state(), 'Caller may clean only when registration confirmed absent and scopes owned' ); return new WP_Error( 'fixture_verification', 'Injected verification failure' ); }
			return $complete();
		} );
		assert_zip( $result instanceof WP_Error && array() === $options, 'Failed callback/completion never silently registers: ' . $mode );
		remove_simulated_copy();
	}
	foreach ( array( 'failed-write', 'corrupt-readback' ) as $fault ) {
		coordination_reset();
		$replacement_option_write = function ( $name, $value, $autoload ) use ( $fault ) {
			if ( 'corrupt-readback' === $fault ) { $GLOBALS['options'][$name] = array( 'schema_version' => 99 ); }
			return false;
		};
		$result = coordinated( function ( $complete, $state ) use ( $fault ) {
			simulated_copy(); assert_zip( $complete() instanceof WP_Error, 'Persistence uncertainty never approves completion' );
			assert_zip( $state() === ( 'failed-write' === $fault ? 'absent' : 'uncertain' ), 'Distinguish known absent from unreadable saved state for cleanup' );
			return new WP_Error( 'fixture_write_failure', 'Injected persistence failure' );
		} );
		assert_zip( $result instanceof WP_Error, 'Write/readback failure returned' );
		unset( $replacement_option_write ); remove_simulated_copy();
	}
	coordination_reset();
	try {
		coordinated( function ( $complete, $state ) use ( &$escaped_complete ) { $escaped_complete = $complete; throw new RuntimeException( 'fixture exception' ); } );
		throw new RuntimeException( 'Exception swallowed' );
	} catch ( RuntimeException $expected ) { assert_zip( 'fixture exception' === $expected->getMessage(), 'Consumer exception preserved' ); }
	assert_zip( array() === $wpdb->held && $escaped_complete() instanceof WP_Error, 'Exception releases scopes and expires completion' );
	coordination_reset();
	$result = coordinated( function ( $complete, $state ) {
		simulated_copy(); $saved = $complete(); assert_zip( 'registered' === $state(), 'Persisted state visible before later failure; caller must preserve files' );
		return new WP_Error( 'fixture_after_save', 'Injected error after saved registration' );
	} );
	assert_zip( $result instanceof WP_Error && $registry->get( $record->plugin_basename ) instanceof TenT\GitHubUpdater\Registry\Registration, 'Post-save error does not erase potentially valid registration' ); remove_simulated_copy();
	coordination_reset(); simulated_copy(); $entered = false;
	assert_zip( coordinated( function () use ( &$entered ) { $entered = true; } ) instanceof WP_Error && ! $entered, 'Already installed identity rejected before consumer' ); remove_simulated_copy();
	echo "PASS: Registry-owned completion under existing tree ownership, strict installed version/URI, expiring one-attempt callbacks, cleanup-state classification, failures/exceptions and unchanged existing mutation API; native installation not implemented.\n";
} finally {
	remove_simulated_copy(); unlink( $zip ); unlink( $root . '/baseline/main.php' ); rmdir( $root . '/baseline' ); rmdir( $root );
}
