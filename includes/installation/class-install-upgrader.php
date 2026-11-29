<?php
/**
 * Native adapter loaded only after Plugin_Upgrader.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/** Binds native installation methods to the protected installation session. */
final class Install_Upgrader extends \Plugin_Upgrader {
	/**
	 * Initialize install upgrader state and concrete dependencies.
	 *
	 * @param mixed           $skin Native upgrader skin for the current operation.
	 * @param Install_Session $session Session for the current operation.
	 */
	public function __construct( $skin, private readonly Install_Session $session ) {
		parent::__construct( $skin ); }
	/**
	 * Delegate a native download through the bound validation session.
	 *
	 * @param mixed $package Selected package, metadata or native package request.
	 * @param mixed $check_signatures Native signature-check flag, retained for API compatibility.
	 * @param mixed $hook_extra Native upgrader identity context.
	 */
	public function download_package( $package, $check_signatures = false, $hook_extra = array() ) {
		return $this->session->download( $package, $hook_extra, $this ); }
	/**
	 * Delegate native unpacking through the protected session.
	 *
	 * @param mixed $package Selected package, metadata or native package request.
	 * @param mixed $delete_package Native package-cleanup flag.
	 */
	public function unpack_package( $package, $delete_package = true ) {
		return $this->session->unpack( $package, $this ); }
	/**
	 * Delegate native copying with the bound install arguments.
	 *
	 * @param mixed $args Original native operation arguments.
	 */
	public function install_package( $args = array() ) {
		$valid = $this->session->install_args( $args, $this );
		return $valid instanceof \WP_Error ? $valid : parent::install_package( $args );
	}
}
