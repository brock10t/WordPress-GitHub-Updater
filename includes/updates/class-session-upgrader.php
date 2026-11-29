<?php
/**
 * Bound adapter around native single-item installation.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Updates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Loaded only after native Plugin_Upgrader is available. */
final class Session_Upgrader extends \Plugin_Upgrader {
	/**
	 * Initialize session upgrader state and concrete dependencies.
	 *
	 * @param mixed          $skin Native upgrader skin for the current operation.
	 * @param Native_Session $session Session for the current operation.
	 */
	public function __construct( $skin, private readonly Native_Session $session ) {
		parent::__construct( $skin ); }
	/**
	 * Delegate a native download through the bound validation session.
	 *
	 * @param mixed $package Selected package, metadata or native package request.
	 * @param mixed $check_signatures Native signature-check flag, retained for API compatibility.
	 * @param mixed $hook_extra Native upgrader identity context.
	 */
	public function download_package( $package, $check_signatures = false, $hook_extra = array() ) {
		$valid = $this->session->download_args( $package, $hook_extra, $this );
		return $valid instanceof \WP_Error ? $valid : parent::download_package( $package, $check_signatures, $hook_extra );
	}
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
		if ( $valid instanceof \WP_Error ) {
			return $valid;
		}
		$result = parent::install_package( $args );
		$this->session->installed( $result );
		return $result;
	}
}
