<?php
/** Native adapter loaded only after Plugin_Upgrader. @package TenTGitHubUpdater */
namespace TenT\GitHubUpdater\Installation;
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Install_Upgrader extends \Plugin_Upgrader {
	public function __construct( $skin, private readonly Install_Session $session ) { parent::__construct( $skin ); }
	public function download_package( $package, $check_signatures = false, $hook_extra = array() ) { return $this->session->download( $package, $hook_extra, $this ); }
	public function unpack_package( $package, $delete_package = true ) { return $this->session->unpack( $package, $this ); }
	public function install_package( $args = array() ) {
		$valid = $this->session->install_args( $args, $this );
		return $valid instanceof \WP_Error ? $valid : parent::install_package( $args );
	}
}
