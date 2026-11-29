<?php
/**
 * Native administration forms for inspected GitHub installation.
 *
 * @package TenTGitHubUpdater
 */
namespace TenT\GitHubUpdater\Admin;

use TenT\GitHubUpdater\GitHub\Check_State;
use TenT\GitHubUpdater\Installation\Install_Session;
use TenT\GitHubUpdater\Installation\Review_Result;
use TenT\GitHubUpdater\Installation\Review_Service;
use TenT\GitHubUpdater\Registry\Installed_Plugins;
use TenT\GitHubUpdater\Registry\Registration;
use TenT\GitHubUpdater\Registry\Registry;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** No automatic activation; handlers never accept posted package/destination identity. */
final class Install_Page {
	public const SLUG = 'wordpress-github-updater-install';
	private ?Review_Result $preview = null;

	public function register_hooks(): void {
		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( $this, 'add_menu' ) );
		$prefix = is_multisite() ? 'network_admin_edit_' : 'admin_post_';
		add_action( $prefix . '10t_gu_install', array( $this, 'handle_install' ) );
	}

	public function add_menu(): void {
		if ( $this->allowed() ) {
			$hook = add_plugins_page( __( 'Install from GitHub', 'wordpress-github-updater' ), __( 'Install from GitHub', 'wordpress-github-updater' ), 'install_plugins', self::SLUG, array( $this, 'render' ) );
			if ( is_string( $hook ) ) {
				add_action( 'load-' . $hook, array( $this, 'inspect_request' ) );
			}
		}
	}

	/** Separate transport boundary for tests; callers pass native slashed POST input. */
	public function process_request( string $operation, array $post, string $method ): Review_Result|Registration|WP_Error {
		if ( ! $this->allowed() ) {
			return $this->error( 'forbidden' );
		}
		if ( 'POST' !== $method || ! in_array( $operation, array( 'inspect', 'install' ), true ) ) {
			return $this->error( 'method' );
		}
		$field = 'inspect' === $operation ? 'repository_url' : 'review_token';
		if ( ! isset( $post['_wpnonce'], $post[$field] ) || ! is_string( $post['_wpnonce'] ) || ! is_string( $post[$field] ) || strlen( $post['_wpnonce'] ) > 256 || strlen( $post[$field] ) > 2048 ) {
			return $this->error( 'input' );
		}
		$nonce = wp_unslash( $post['_wpnonce'] );
		$value = wp_unslash( $post[$field] );
		if ( 'install' === $operation && ! preg_match( '/\A[a-f0-9]{64}\z/', $value ) ) {
			return $this->error( 'input' );
		}
		$this->load();
		$action = 'inspect' === $operation ? Review_Service::preview_action() : Review_Service::confirmation_action( $value );
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return $this->error( 'nonce' );
		}
		// Suppress native progress output before fixed redirects; views use safe notices.
		ob_start();
		try {
			if ( 'inspect' === $operation ) {
				return ( new Review_Service() )->preview( $value, $nonce );
			}
			if ( ! class_exists( '\Automatic_Upgrader_Skin' ) ) {
				require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			}
			return ( new Install_Session() )->run( $value, $nonce, new \Automatic_Upgrader_Skin() );
		} catch ( \Throwable $exception ) {
			return $this->error( 'failed' );
		}
		finally {
			ob_end_clean();
		}
	}

	/** Runs before native admin headers, so failed inspection can redirect safely. */
	public function inspect_request(): void {
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			$result = $this->process_request( 'inspect', $_POST, 'POST' );
			if ( $result instanceof Review_Result ) {
				$this->preview = $result;
				return;
			}
			if ( in_array( $result->get_error_code(), array( 'github_updater_install_admin_forbidden', 'github_updater_install_admin_nonce', 'github_updater_install_check_forbidden', 'github_updater_install_check_nonce' ), true ) ) {
				wp_die( esc_html__( 'This installation request could not be authorized. Refresh the page and use its form.', 'wordpress-github-updater' ), '', array( 'response' => 403 ) );
			}
			$this->finish( $result, 'inspect' );
		}
	}

	public function render(): void {
		$this->require_access();
		$this->load();
		if ( $this->preview instanceof Review_Result ) {
			$this->render_review( $this->preview );
			return;
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Install from GitHub', 'wordpress-github-updater' ) . '</h1>';
		$notice = get_site_transient( $this->notice_key() );
		delete_site_transient( $this->notice_key() );
		if ( is_array( $notice ) && isset( $notice['message'] ) && is_string( $notice['message'] ) ) {
			$success = true === ( $notice['success'] ?? false );
			echo '<div class="notice notice-' . ( $success ? 'success' : 'error' ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>';
			if ( $success && is_string( $notice['basename'] ?? null ) ) {
				$this->activation_link( $notice['basename'] );
			}
		}
		echo '<p>' . esc_html__( 'Inspect a public repository, review its plugin package, then choose whether to install and register it. Existing plugin directories are never replaced.', 'wordpress-github-updater' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $this->page_url() ) . '">';
		$this->action_field( 'inspect' );
		wp_nonce_field( Review_Service::preview_action() );
		echo '<p><label for="10t-install-repository">' . esc_html__( 'GitHub repository URL', 'wordpress-github-updater' ) . '</label><br><input class="regular-text" id="10t-install-repository" name="repository_url" type="url" aria-describedby="10t-install-repository-help" placeholder="https://github.com/owner/repository" required></p>';
		echo '<p id="10t-install-repository-help">' . esc_html__( 'Use the public repository root URL: https://github.com/owner/repository.', 'wordpress-github-updater' ) . '</p>';
		submit_button( __( 'Inspect repository', 'wordpress-github-updater' ) );
		echo '</form></div>';
	}

	/** Render only checked POST preview data; raw token lives in this response's form body. */
	public function render_review( Review_Result $result ): void {
		$this->require_access();
		if ( ! $result->review->is_current() || ! is_string( $result->review->token ) ) {
			wp_die( esc_html__( 'This review expired. Inspect the repository again.', 'wordpress-github-updater' ), '', array( 'response' => 403 ) );
		}
		$data = $result->review->to_array();
		$identity = $data['identity'];
		$headers = $result->package->headers;
		echo '<div class="wrap"><h1>' . esc_html__( 'Review plugin installation', 'wordpress-github-updater' ) . '</h1><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Inspected plugin package details', 'wordpress-github-updater' ) . '</caption><tbody>';
		$rows = array(
			__( 'Plugin', 'wordpress-github-updater' ) => $headers['Name'],
			__( 'Version', 'wordpress-github-updater' ) => $identity['version'],
			__( 'Repository', 'wordpress-github-updater' ) => $identity['repository_url'],
			__( 'Plugin basename', 'wordpress-github-updater' ) => $result->package->registration->plugin_basename,
			__( 'Destination directory', 'wordpress-github-updater' ) => $result->package->registration->plugin_slug,
			__( 'ZIP asset', 'wordpress-github-updater' ) => $identity['asset']['name'],
			__( 'Download bytes', 'wordpress-github-updater' ) => (string) $identity['asset']['size'],
			__( 'Requires WordPress', 'wordpress-github-updater' ) => $headers['RequiresWP'] ?: __( 'Not declared', 'wordpress-github-updater' ),
			__( 'Requires PHP', 'wordpress-github-updater' ) => $headers['RequiresPHP'] ?: __( 'Not declared', 'wordpress-github-updater' ),
		);
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table><p>' . esc_html__( 'Only install code you trust. Repository identity does not establish code safety. This review expires after 15 minutes; installation checks the package again. Activation is a separate choice after installation.', 'wordpress-github-updater' ) . '</p>';
		echo '<form method="post" action="' . esc_url( $this->action_url( 'install' ) ) . '">';
		$this->action_field( 'install' );
		echo '<input type="hidden" name="review_token" value="' . esc_attr( $result->review->token ) . '">';
		wp_nonce_field( Review_Service::confirmation_action( $result->review->token ) );
		submit_button( __( 'Install and register', 'wordpress-github-updater' ) );
		echo '</form><p><a href="' . esc_url( $this->page_url() ) . '">' . esc_html__( 'Cancel', 'wordpress-github-updater' ) . '</a></p></div>';
	}

	public function handle_install(): void {
		$this->handle( 'install' );
	}

	private function handle( string $operation ): void {
		$result = $this->process_request( $operation, $_POST, $_SERVER['REQUEST_METHOD'] ?? '' );
		if ( $result instanceof WP_Error && in_array( $result->get_error_code(), array( 'github_updater_install_admin_forbidden', 'github_updater_install_admin_method', 'github_updater_install_admin_nonce', 'github_updater_install_check_forbidden', 'github_updater_install_check_nonce' ), true ) ) {
			wp_die( esc_html__( 'This installation request could not be authorized. Refresh the page and use its form.', 'wordpress-github-updater' ), '', array( 'response' => 403 ) );
		}
		$this->finish( $result, $operation );
	}


	private function finish( Registration|WP_Error $result, string $operation ): void {
		$this->load();
		$success = $result instanceof Registration;
		$message = $success ? __( 'Plugin installed and registered. Activation is optional; the installer did not activate it.', 'wordpress-github-updater' ) : $this->safe_error( $result, $operation );
		$notice = array( 'success' => $success, 'message' => $message );
		if ( $success ) {
			$notice['basename'] = $result->plugin_basename;
		}
		set_site_transient( $this->notice_key(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( $this->page_url(), 303 );
		exit;
	}


	private function activation_link( string $basename ): void {
		$record = ( new Registry() )->get( $basename );
		$headers = ( new Installed_Plugins() )->get( $basename );
		if ( $record instanceof WP_Error || $headers instanceof WP_Error || is_plugin_active( $basename ) || ! current_user_can( 'activate_plugin', $basename ) ) {
			return;
		}
		$url = ( is_multisite() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' ) ) . '?action=activate&plugin=' . rawurlencode( $basename ) . ( is_multisite() ? '&networkwide=1' : '' );
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( $url, 'activate-plugin_' . $basename ) ) . '">' . esc_html( is_multisite() ? __( 'Network activate plugin', 'wordpress-github-updater' ) : __( 'Activate plugin', 'wordpress-github-updater' ) ) . '</a></p>';
	}

	private function safe_error( WP_Error $error, string $operation ): string {
		// Fixed local copy only; never echo arbitrary WP_Error messages/data.
		if ( 'inspect' === $operation ) {
			$messages = array(
				'github_updater_install_no_releases' => __( 'No stable published release was found. Publish a stable GitHub release with one uploaded plugin-directory.zip asset, then inspect again. Tags and source-code archives alone are not supported. No plugin was installed.', 'wordpress-github-updater' ),
				'github_updater_install_check_filesystem' => __( 'Inspection requires direct WordPress filesystem access. Check the filesystem method and plugin-directory permissions, then inspect again. FTP/SSH installation is not supported. No plugin was installed.', 'wordpress-github-updater' ),
				'github_updater_install_destination_filesystem' => __( 'The direct WordPress filesystem connection is unavailable. Inspect again after checking the filesystem configuration. No plugin was installed.', 'wordpress-github-updater' ),
				'github_updater_install_destination_root' => __( 'The plugins directory must be writable, canonical and safely inspectable. Check its permissions and path, then inspect again. No plugin was installed.', 'wordpress-github-updater' ),
			);
			if ( isset( $messages[$error->get_error_code()] ) ) {
				return $messages[$error->get_error_code()];
			}
		}
		$state = Check_State::from_error( $error );
		if ( 'unknown_error' !== $state->status ) {
			return $state->title . ' ' . $state->message . ' ' . $state->guidance;
		}
		return 'install' === $operation
			? __( 'Installation did not complete normally. Check the registry, Plugins screen and any retained destination before retrying. Inspect the repository again for a new review.', 'wordpress-github-updater' )
			: __( 'Inspection failed. Check the public repository, release ZIP, runtime requirements and direct filesystem access, then inspect again. No plugin was installed.', 'wordpress-github-updater' );
	}

	private function allowed(): bool {
		return is_admin() && is_network_admin() === is_multisite() && current_user_can( 'install_plugins' ) && current_user_can( 'update_plugins' ) && ( ! is_multisite() || current_user_can( 'manage_network_plugins' ) );
	}

	private function require_access(): void {
		if ( ! $this->allowed() ) {
			wp_die( esc_html__( 'You cannot install GitHub plugins here.', 'wordpress-github-updater' ), '', array( 'response' => 403 ) );
		}
	}

	private function error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_install_admin_' . $code, __( 'The installation form could not be verified. Refresh the page and submit its form.', 'wordpress-github-updater' ) );
	}

	private function page_url(): string {
		return is_multisite() ? network_admin_url( 'plugins.php?page=' . self::SLUG ) : admin_url( 'plugins.php?page=' . self::SLUG );
	}

	private function action_url( string $action ): string {
		return is_multisite() ? network_admin_url( 'edit.php?action=10t_gu_' . $action ) : admin_url( 'admin-post.php' );
	}

	private function action_field( string $action ): void {
		if ( ! is_multisite() ) {
			echo '<input type="hidden" name="action" value="10t_gu_' . esc_attr( $action ) . '">';
		}
	}

	private function notice_key(): string {
		return '10t_gu_install_notice_' . hash( 'sha256', ( is_multisite() ? 'network:' . get_current_network_id() : 'site:' . get_current_blog_id() ) . ':' . get_current_user_id() . ':' . wp_get_session_token() );
	}


	private function load(): void {
		foreach ( array(
			'github/class-api-client.php', 'github/class-stable-releases.php', 'github/class-cached-releases.php', 'github/class-release-tag.php', 'github/class-version-comparison.php', 'github/class-release-asset.php', 'github/class-check-state.php',
			'packages/class-archive-manifest.php', 'packages/class-zip-inspector.php', 'packages/class-zip-contents.php', 'packages/class-plugin-headers.php', 'packages/class-packaged-plugin.php', 'packages/class-asset-downloader.php', 'packages/class-staged-files.php',
			'updates/class-upgrade-lock.php', 'installation/class-release-discovery.php', 'installation/class-package-discovery.php', 'installation/class-destination-check.php', 'installation/class-review-record.php', 'installation/class-review-storage.php', 'installation/class-review-result.php', 'installation/class-review-service.php', 'installation/class-install-session.php',
		) as $file ) { require_once dirname( __DIR__ ) . '/' . $file; }
	}
}
