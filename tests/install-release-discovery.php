<?php
/** Pure new-install metadata discovery; no invented installed identity. @package TenTGitHubUpdater */
use TenT\GitHubUpdater\Installation\Release_Discovery;
use TenT\GitHubUpdater\GitHub\Repository;
require __DIR__ . '/support/metadata-environment.php';
require dirname( __DIR__ ) . '/includes/installation/class-release-discovery.php';
set_error_handler( function ( $severity, $message, $file, $line ) { throw new ErrorException( $message, 0, $severity, $file, $line ); } );
$repo = Repository::from_url( 'https://github.com/owner/repository' );
matrix_reset( array() );
$matrix_plugins = array();
function discover_asset( string $tag, string $name, int $id = 10 ): array {
	return array( 'id' => $id, 'name' => $name, 'state' => 'uploaded', 'size' => 1024, 'url' => 'https://api.github.com/repos/owner/repository/releases/assets/' . $id, 'browser_download_url' => 'https://github.com/owner/repository/releases/download/' . rawurlencode( $tag ) . '/' . rawurlencode( $name ) );
}
function discover_release( int $id, string $tag ): array {
	$release = matrix_release( $id, $tag );
	$release['assets'] = array( discover_asset( $tag, 'Different.Plugin.zip' ) );
	return $release;
}
function discovery_error( array $releases, string $code ): void {
	$result = Release_Discovery::select( $releases, $GLOBALS['repo'] );
	matrix_assert( $result instanceof WP_Error && $result->get_error_code() === $code, 'Expected ' . $code );
}
$zero = discover_release( 1, 'v0.0' );
$result = Release_Discovery::select( array( $zero ), $repo );
matrix_assert( $result instanceof Release_Discovery && '0.0' === $result->version && 'Different.Plugin.zip' === $result->asset->name && ! property_exists( $result, 'plugin_basename' ), 'Zero version valid without installed baseline; repository/filename/main remain separate identities' );
try { $result->version = '9.0'; throw new RuntimeException( 'Mutable result' ); } catch ( Error $expected ) {}
$high = discover_release( 2, 'v10.0' );
$low = discover_release( 3, 'v9.9' );
$low['published_at'] = '2026-11-23T12:00:00Z';
matrix_assert( 2 === Release_Discovery::select( array( $low, $high ), $repo )->release_id, 'Numeric highest wins despite publication order' );
$equivalent = discover_release( 4, '10.0.0' );
discovery_error( array( $high, $equivalent ), 'github_updater_install_version_ambiguous' );
$highest = discover_release( 5, 'v11.0' );
matrix_assert( 5 === Release_Discovery::select( array( $high, $equivalent, $highest ), $repo )->release_id, 'Lower equivalent versions do not block a unique higher release' );
$invalid = discover_release( 6, 'stable' );
discovery_error( array( $high, $invalid ), 'github_updater_unsupported_release_tag' );
discovery_error( array(), 'github_updater_install_no_releases' );
discovery_error( array( $high, $high ), 'github_updater_invalid_release_metadata' );
$draft = $high; $draft['draft'] = true;
discovery_error( array( $draft ), 'github_updater_invalid_release_metadata' );
$missing = $highest; $missing['assets'] = array();
discovery_error( array( $low, $missing ), 'github_updater_install_asset_missing' );
$many = $high; $many['assets'][] = discover_asset( 'v10.0', 'another.zip', 11 );
discovery_error( array( $many ), 'github_updater_install_asset_ambiguous' );
$duplicate = $high; $duplicate['assets'][] = $duplicate['assets'][0];
discovery_error( array( $duplicate ), 'github_updater_install_asset_ambiguous' );
$duplicate_id = $high; $duplicate_id['assets'][] = discover_asset( 'v10.0', 'notes.txt' );
discovery_error( array( $duplicate_id ), 'github_updater_install_asset_ambiguous' );
$boundary = $high; $boundary['assets'] = array( discover_asset( 'v10.0', str_repeat( 'a', 100 ) . '.zip' ) ); $boundary['assets'][0]['size'] = 52428800;
matrix_assert( Release_Discovery::select( array( $boundary ), $repo ) instanceof Release_Discovery, 'Exact filename and declared size boundaries supported' );
$support = $high; $support['assets'][] = discover_asset( 'v10.0', 'SHA256SUMS', 11 );
matrix_assert( Release_Discovery::select( array( $support ), $repo ) instanceof Release_Discovery, 'Well-formed non-ZIP supporting asset ignored' );
$support['assets'][1] = array( 'name' => 'SHA256SUMS' );
discovery_error( array( $support ), 'github_updater_invalid_asset_metadata' );
foreach ( array( 'plugin.ZIP', 'plugin.zip ', '../plugin.zip', 'CON.zip', 'aux.more.zip', 'plugin..zip', '.hidden.zip', 'café.zip', str_repeat( 'a', 101 ) . '.zip' ) as $name ) {
	$bad = $high; $bad['assets'] = array( discover_asset( 'v10.0', $name ) );
	discovery_error( array( $bad ), 'github_updater_install_asset_filename' );
}
foreach ( array( array( 'size' => 52428801 ), array( 'size' => 0 ), array( 'state' => 'starter' ), array( 'id' => '10' ), array( 'url' => 'https://api.github.com/repos/owner/other/releases/assets/10' ), array( 'browser_download_url' => 'https://github.com/owner/repository/archive/refs/tags/v10.0.zip' ) ) as $changes ) {
	$bad = $high; $bad['assets'][0] = array_replace( $bad['assets'][0], $changes );
	$code = isset( $changes['size'] ) && $changes['size'] > 52428800 ? 'github_updater_install_asset_size' : ( isset( $changes['url'] ) || isset( $changes['browser_download_url'] ) ? 'github_updater_release_asset_url_mismatch' : 'github_updater_invalid_asset_metadata' );
	discovery_error( array( $bad ), $code );
}
matrix_assert( array() === $matrix_requests && array() === $matrix_cache && array() === $matrix_plugins, 'Discovery performs no HTTP, cache writes or installed-plugin operations' );
echo "PASS: new-install zero/highest numeric selection, ties/invalid scans/tags, no fallback, portable unique ZIP discovery and shared endpoint/metadata validation; pure metadata only.\n";
