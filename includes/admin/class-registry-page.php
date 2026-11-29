<?php
/**
 * Native management controls for explicit registrations.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Admin;

use TenT\GitHubUpdater\Admin_Nonce;
use TenT\GitHubUpdater\GitHub\Check_State;
use TenT\GitHubUpdater\GitHub\Release_Candidate;
use TenT\GitHubUpdater\GitHub\Release_Check;
use TenT\GitHubUpdater\Registry\Installed_Plugins;
use TenT\GitHubUpdater\Registry\Registration;
use TenT\GitHubUpdater\Registry\Registry;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/class-admin-nonce.php';

/** Registry screen and metadata-check POST handlers; no plugin installation/replacement. */
final class Registry_Page {
	public const SLUG = 'wordpress-github-updater';

	/**
	 * Initialize registry page state and concrete dependencies.
	 *
	 * @param Registry          $registry Explicit registry operations.
	 * @param Installed_Plugins $installed Installed plugin listing.
	 */
	public function __construct(
		private readonly Registry $registry = new Registry(),
		private readonly Installed_Plugins $installed = new Installed_Plugins()
	) {}

	/**
	 * Register only the correct administration context and authenticated routes.
	 */
	public function register_hooks(): void {
		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( $this, 'add_menu' ) );
		$prefix = is_multisite() ? 'network_admin_edit_' : 'admin_post_';
		add_action( $prefix . '10t_gu_register', array( $this, 'handle_register' ) );
		add_action( $prefix . '10t_gu_remove', array( $this, 'handle_remove' ) );
		add_action( $prefix . '10t_gu_check', array( $this, 'handle_check' ) );
	}

	/**
	 * Add a native submenu only for users able to perform registry mutations.
	 */
	public function add_menu(): void {
		if ( $this->can_manage() ) {
			add_plugins_page( __( 'GitHub Updater', 'wordpress-github-updater' ), __( 'GitHub Updater', 'wordpress-github-updater' ), 'update_plugins', self::SLUG, array( $this, 'render' ) );
		}
	}

	/**
	 * Process a registration POST and redirect to the fixed management page.
	 */
	public function handle_register(): void {
		$this->handle( 'register' );
	}

	/**
	 * Process a record-removal POST and redirect to the fixed management page.
	 */
	public function handle_remove(): void {
		$this->handle( 'remove' );
	}

	/**
	 * Check one exact registration; native offers are rebuilt by core afterward.
	 */
	public function handle_check(): void {
		$this->handle( 'check' );
	}

	/**
	 * Validate the transport/security boundary before invoking registry operations.
	 *
	 * Kept separate from redirects so integration checks can inspect results.
	 * Values are unslashed and validated without rewriting canonical basenames.
	 *
	 * @param string               $operation Register, remove or check.
	 * @param array<string, mixed> $post Slashed WordPress POST values.
	 * @param string               $method HTTP request method.
	 * @return Registration|true|WP_Error
	 */
	public function process_request( string $operation, array $post, string $method ): Registration|true|WP_Error {
		if ( ! $this->can_manage() ) {
			return new WP_Error( 'github_updater_admin_forbidden', __( 'You cannot manage GitHub registrations in this administration context.', 'wordpress-github-updater' ) );
		}
		if ( 'POST' !== $method || ! in_array( $operation, array( 'register', 'remove', 'check' ), true ) ) {
			return new WP_Error( 'github_updater_invalid_request_method', __( 'Submit a management form using POST.', 'wordpress-github-updater' ) );
		}
		if ( ! isset( $post['_wpnonce'] ) || ! is_string( $post['_wpnonce'] ) ) {
			return new WP_Error( 'github_updater_invalid_nonce', __( 'The form could not be verified. Refresh the page and try again.', 'wordpress-github-updater' ) );
		}
		foreach ( array( 'plugin_basename' ) as $field ) {
			if ( ! isset( $post[ $field ] ) || ! is_string( $post[ $field ] ) ) {
				return $this->invalid_input();
			}
		}
		$basename = wp_unslash( $post['plugin_basename'] );
		$nonce    = wp_unslash( $post['_wpnonce'] );
		$action   = Admin_Nonce::action( '10t_gu_' . $operation . ( 'register' !== $operation ? '_' . $basename : '' ) );
		if ( strlen( $basename ) > 511 || strlen( $nonce ) > 256 ) {
			return $this->invalid_input();
		}
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return new WP_Error( 'github_updater_invalid_nonce', __( 'The form expired or could not be verified. Refresh the page and try again.', 'wordpress-github-updater' ) );
		}
		if ( 'check' === $operation ) {
			$this->load_metadata();
			require_once __DIR__ . '/class-manual-check.php';
			return ( new Manual_Check( $this->registry, $this->installed ) )->run( $basename );
		}
		if ( 'remove' === $operation ) {
			return $this->registry->remove( $basename );
		}
		if ( ! isset( $post['repository_url'] ) || ! is_string( $post['repository_url'] ) || strlen( $post['repository_url'] ) > 2048 || ( array_key_exists( 'allow_pending', $post ) && ( ! is_string( $post['allow_pending'] ) || '1' !== $post['allow_pending'] ) ) ) {
			return $this->invalid_input();
		}

		return $this->registry->register( $basename, wp_unslash( $post['repository_url'] ), isset( $post['allow_pending'] ) && '1' === $post['allow_pending'] );
	}

	/**
	 * Render the registered list and a small native HTML registration form.
	 */
	public function render(): void {
		if ( ! $this->can_manage() ) {
			wp_die( esc_html__( 'You cannot manage GitHub registrations here.', 'wordpress-github-updater' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'GitHub Updater', 'wordpress-github-updater' ) . '</h1>';
		$notice = get_site_transient( $this->notice_key() );
		delete_site_transient( $this->notice_key() );
		if ( is_array( $notice ) && isset( $notice['message'] ) && is_string( $notice['message'] ) ) {
			$this->notice( $notice['message'], isset( $notice['type'] ) && 'success' === $notice['type'] ? 'success' : 'error' );
		}
		echo '<p>' . esc_html__( 'Manage explicit GitHub associations for installed plugins. Use WordPress’s Plugins screen for activation, updates, automatic-update choices and deletion.', 'wordpress-github-updater' ) . '</p>';
		$this->navigation();
		$records = $this->registry->all();
		if ( $records instanceof WP_Error ) {
			$this->notice( $records->get_error_message(), 'error' );
			echo '</div>';
			return;
		}
		$plugins = $this->installed->all();
		echo '<h2>' . esc_html__( 'Registered plugins', 'wordpress-github-updater' ) . '</h2><table class="widefat striped"><caption class="screen-reader-text">' . esc_html__( 'Registered plugins and available management actions', 'wordpress-github-updater' ) . '</caption><thead><tr>';
		foreach ( array( __( 'Plugin', 'wordpress-github-updater' ), __( 'Installed version', 'wordpress-github-updater' ), __( 'Repository', 'wordpress-github-updater' ), __( 'Header status', 'wordpress-github-updater' ), __( 'Update information', 'wordpress-github-updater' ), __( 'Action', 'wordpress-github-updater' ) ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $records as $basename => $record ) {
			$headers = $plugins[ $basename ] ?? array();
			$status  = $this->registry->check_update_uri( $basename );
			echo '<tr><th scope="row"><strong>' . esc_html( $headers['Name'] ?? $basename ) . '</strong><br><code>' . esc_html( $basename ) . '</code><br>';
			echo esc_html( isset( $plugins[ $basename ] ) ? __( 'Installed', 'wordpress-github-updater' ) : __( 'Not installed — registration retained', 'wordpress-github-updater' ) );
			echo '</th><td>' . esc_html( $headers['Version'] ?? '—' ) . '</td>';
			echo '<td><a href="' . esc_url( $record->repository_url ) . '">' . esc_html( $record->repository_url ) . '</a></td><td>';
			if ( $status instanceof WP_Error ) {
				echo esc_html( $status->get_error_message() );
				$data = $status->get_error_data();
				if ( is_array( $data ) && isset( $data['expected_update_uri'] ) && is_string( $data['expected_update_uri'] ) ) {
					echo '<br><code>' . esc_html( 'Update URI: ' . $data['expected_update_uri'] ) . '</code>';
				}
			} else {
				echo esc_html__( 'Compatible Update URI header. Use WordPress’s Plugins screen for update offers.', 'wordpress-github-updater' );
			}
			echo '</td><td>';
			$this->release_status( $record, $status );
			echo '</td><td><form method="post" action="' . esc_url( $this->action_url( 'remove' ) ) . '">';
			$this->action_fields( 'remove', $basename );
			echo '<input type="hidden" name="plugin_basename" value="' . esc_attr( $basename ) . '">';
			submit_button(
				__( 'Remove registration', 'wordpress-github-updater' ),
				'secondary',
				'submit',
				false,
				array(
					'id'         => '10t-gu-remove-' . hash( 'sha256', $basename ),
					'aria-label' => sprintf( /* translators: %s: Installed plugin basename. */ __( 'Remove registration for %s', 'wordpress-github-updater' ), $basename ),
				)
			);
			echo '</form><form method="post" action="' . esc_url( $this->action_url( 'check' ) ) . '">';
			$this->action_fields( 'check', $basename );
			echo '<input type="hidden" name="plugin_basename" value="' . esc_attr( $basename ) . '">';
			submit_button(
				__( 'Check now', 'wordpress-github-updater' ),
				'secondary',
				'check',
				false,
				array(
					'id'         => '10t-gu-check-' . hash( 'sha256', $basename ),
					'aria-label' => sprintf( /* translators: %s: Installed plugin basename. */ __( 'Check now for %s', 'wordpress-github-updater' ), $basename ),
				)
			);
			echo '</form></td></tr>';
		}
		if ( array() === $records ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No plugins are registered.', 'wordpress-github-updater' ) . '</td></tr>';
		}
		echo '</tbody></table><p>' . esc_html__( 'Removing a registration does not uninstall or deactivate the plugin. To change its repository, remove the registration and register the installed plugin again.', 'wordpress-github-updater' ) . '</p>';
		echo '<p>' . esc_html__( 'Update information combines current installed headers with unexpired cached GitHub metadata. Rendering this table does not refresh GitHub. A newer release still requires package validation during updating.', 'wordpress-github-updater' ) . '</p>';
		$this->registration_form( $plugins, $records );
		echo '</div>';
	}

	/**
	 * Check the current administration context and registry capabilities.
	 *
	 * @return bool Whether the current admin context and capabilities allow management.
	 */
	private function can_manage(): bool {
		return is_admin() && current_user_can( 'update_plugins' )
			&& ( is_multisite() ? is_network_admin() && current_user_can( 'manage_network_plugins' ) : ! is_network_admin() );
	}

	/**
	 * Authorize the submission and redirect with a one-time local notice.
	 *
	 * @param string $operation Register, remove or check.
	 */
	private function handle( string $operation ): void {
		$result = $this->process_request( $operation, $_POST, $_SERVER['REQUEST_METHOD'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process_request validates context, capabilities, scalars, unslashing and the scoped nonce before effects. Raw transport is passed to strict process_request validation; never normalize an invalid method or identity.
		if ( $result instanceof WP_Error && in_array( $result->get_error_code(), array( 'github_updater_admin_forbidden', 'github_updater_invalid_nonce', 'github_updater_invalid_request_method' ), true ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 403 ) );
		}
		$message = $result instanceof WP_Error ? $result->get_error_message() : ( 'remove' === $operation ? __( 'Registration removed. The installed plugin was not changed.', 'wordpress-github-updater' ) : __( 'Registration saved. Review its header status below.', 'wordpress-github-updater' ) );
		if ( 'check' === $operation ) {
			$this->load_metadata();
			$message = $result instanceof WP_Error ? $this->check_error( $result ) : __( 'GitHub check completed. Review the result below. WordPress’s plugin-update cache was cleared; open Plugins to let core refresh update offers. No plugin was updated.', 'wordpress-github-updater' );
		}
		set_site_transient(
			$this->notice_key(),
			array(
				'message' => $message,
				'type'    => $result instanceof WP_Error ? 'error' : 'success',
			),
			MINUTE_IN_SECONDS
		);
		$url = is_multisite() ? network_admin_url( 'plugins.php?page=' . self::SLUG ) : admin_url( 'plugins.php?page=' . self::SLUG );
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * Render exact installed identities and explicit pending-registration consent.
	 *
	 * @param array<string, array<string, mixed>> $plugins Installed headers.
	 * @param array<string, Registration>         $records Registered records.
	 */
	private function registration_form( array $plugins, array $records ): void {
		echo '<h2>' . esc_html__( 'Register an installed plugin', 'wordpress-github-updater' ) . '</h2><form method="post" action="' . esc_url( $this->action_url( 'register' ) ) . '">';
		$this->action_fields( 'register', '' );
		$choices  = $this->registration_choices( $plugins, $records );
		$eligible = count( array_filter( $choices, static fn( array $choice ): bool => '' === $choice['reason'] ) );
		echo '<p><label for="10t-gu-plugin">' . esc_html__( 'Installed plugin', 'wordpress-github-updater' ) . '</label><br><select id="10t-gu-plugin" name="plugin_basename" aria-describedby="10t-gu-eligibility" required' . ( 0 === $eligible ? ' disabled' : '' ) . '><option value="">' . esc_html__( 'Select a plugin', 'wordpress-github-updater' ) . '</option>';
		foreach ( $choices as $basename => $choice ) {
			$label = $choice['name'] . ' (' . $basename . ')' . ( '' === $choice['reason'] ? '' : ' — ' . $choice['reason'] );
			echo '<option value="' . esc_attr( $basename ) . '"' . ( '' === $choice['reason'] ? '' : ' disabled' ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p><label for="10t-gu-repository">' . esc_html__( 'GitHub repository URL', 'wordpress-github-updater' ) . '</label><br><input class="regular-text" id="10t-gu-repository" type="url" name="repository_url" aria-describedby="10t-gu-repository-help" placeholder="https://github.com/owner/repository" required></p>';
		echo '<p id="10t-gu-repository-help">' . esc_html__( 'Use the public repository root URL: https://github.com/owner/repository.', 'wordpress-github-updater' ) . '</p>';
		echo '<p><label><input type="checkbox" name="allow_pending" value="1"> ' . esc_html__( 'If the Update URI header is missing, save a pending registration. GitHub updates remain blocked until the header is corrected.', 'wordpress-github-updater' ) . '</label></p>';
		echo '<p>' . esc_html__( 'Plugins must use their own directory. Explicitly disabled or conflicting Update URI headers must be corrected by the plugin author before registration.', 'wordpress-github-updater' ) . '</p>';
		echo '<p id="10t-gu-eligibility">' . esc_html__( 'Unavailable choices explain their restriction. Each managed plugin must have its own directory with one plugin entry point. Registration is checked again when submitted.', 'wordpress-github-updater' ) . '</p>';
		if ( 0 === $eligible ) {
			echo '<p>' . esc_html__( 'No eligible installed plugins are available to register.', 'wordpress-github-updater' ) . '</p>';
		}
		submit_button( __( 'Register plugin', 'wordpress-github-updater' ), 'primary', 'submit', true, 0 === $eligible ? array( 'disabled' => 'disabled' ) : array() );
		echo '</form>';
	}

	/**
	 * Fixed presentation only; cached/remote WP_Error text is never a notice.
	 *
	 * @param WP_Error $error Failure to classify or propagate.
	 * @return string Validated result or operation outcome.
	 */
	private function check_error( WP_Error $error ): string {
		$local = array(
			'github_updater_manual_check_cache'     => __( 'WordPress’s plugin-update cache could not be cleared. GitHub metadata may have changed; review the result below and retry later. No plugin was updated.', 'wordpress-github-updater' ),
			'github_updater_manual_check_changed'   => __( 'The registration or installed headers changed during the check. Review the current state and check again. No plugin was updated.', 'wordpress-github-updater' ),
			'github_updater_manual_check_forbidden' => __( 'Permission or administration context changed. Refresh the management page before retrying.', 'wordpress-github-updater' ),
		);
		if ( isset( $local[ $error->get_error_code() ] ) ) {
			return $local[ $error->get_error_code() ]; }
		$state = Check_State::from_error( $error );
		return 'unknown_error' === $state->status
			? __( 'The check did not complete. Review the result and registration below before retrying. No plugin was updated.', 'wordpress-github-updater' )
			: $state->title . ' ' . $state->message . ' ' . $state->guidance;
	}

	/**
	 * Render safe metadata-only information; never expose a package pointer.
	 *
	 * @param Registration  $record Current identity or actor-bound review snapshot.
	 * @param true|WP_Error $ready Ready for the current operation.
	 */
	private function release_status( Registration $record, true|WP_Error $ready ): void {
		$this->load_metadata();
		$result = $ready instanceof WP_Error ? $ready : ( new Release_Check() )->peek( $record );
		if ( null === $result ) {
			echo esc_html__( 'No current cached check. Use WordPress’s Plugins screen to check for updates.', 'wordpress-github-updater' );
			return;
		}
		if ( $result instanceof Release_Candidate ) {
			echo '<strong>' . esc_html__( 'Newer release in cached metadata:', 'wordpress-github-updater' ) . ' ' . esc_html( $result->version ) . '</strong><br>';
			echo esc_html__( 'Use WordPress’s Plugins screen for update offers. Package validation is still required.', 'wordpress-github-updater' );
			return;
		}
		$state = $result instanceof WP_Error ? Check_State::from_error( $result ) : $result;
		echo '<strong>' . esc_html( $state->title ) . '</strong><br>' . esc_html( $state->message ) . '<br>' . esc_html( $state->guidance );
		if ( null !== $state->retry_at ) {
			echo '<br>' . esc_html__( 'Retry no earlier than:', 'wordpress-github-updater' ) . ' ' . esc_html( gmdate( 'Y-m-d H:i:s', $state->retry_at ) . ' UTC' );
		}
	}

	/**
	 * Concrete metadata classes only; loading them performs no retrieval.
	 */
	private function load_metadata(): void {
		foreach ( array(
			'github/class-api-client.php',
			'github/class-stable-releases.php',
			'github/class-cached-releases.php',
			'github/class-release-tag.php',
			'github/class-version-comparison.php',
			'github/class-release-asset.php',
			'github/class-release-candidate.php',
			'github/class-release-selector.php',
			'github/class-check-state.php',
			'github/class-release-check.php',
		) as $file ) {
			require_once dirname( __DIR__ ) . '/' . $file;
		}
	}

	/**
	 * Link to existing native workflows without duplicating activation/update controls.
	 */
	private function navigation(): void {
		$links = array();
		if ( current_user_can( 'activate_plugins' ) ) {
			$url     = is_multisite() ? network_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' );
			$links[] = '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Manage installed plugins', 'wordpress-github-updater' ) . '</a>';
		}
		if ( current_user_can( 'install_plugins' ) ) {
			$path    = 'plugins.php?page=wordpress-github-updater-install';
			$url     = is_multisite() ? network_admin_url( $path ) : admin_url( $path );
			$links[] = '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Install from GitHub', 'wordpress-github-updater' ) . '</a>';
		}
		if ( array() !== $links ) {
			echo '<p>' . implode( ' ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each fixed anchor already escapes its URL and translated label before joining the markup.
		}
	}

	/**
	 * Presentation hints only; Registry remains authoritative at submission time.
	 * No repository identity is fabricated to check directory eligibility.
	 *
	 * @param array<string, array<string, mixed>> $plugins Installed headers.
	 * @param array<string, Registration>         $records Current registrations.
	 * @return array<string, array{name: string, reason: string}>
	 */
	private function registration_choices( array $plugins, array $records ): array {
		$directories = array();
		$managed     = array();
		foreach ( $plugins as $basename => $headers ) {
			$directory                 = strtolower( dirname( $basename ) );
			$directories[ $directory ] = ( $directories[ $directory ] ?? 0 ) + 1;
		}
		foreach ( $records as $record ) {
			$managed[ strtolower( $record->plugin_slug ) ] = true;
		}
		$updater = strtolower( dirname( plugin_basename( dirname( __DIR__, 2 ) . '/wordpress-github-updater.php' ) ) );
		$choices = array();
		foreach ( $plugins as $basename => $headers ) {
			$directory = strtolower( dirname( $basename ) );
			if ( isset( $records[ $basename ] ) || $directory === $updater ) {
				continue;
			}
			$reason = '';
			if ( ! Registration::is_supported_basename( $basename ) ) {
				$reason = __( 'unsupported standalone file or path', 'wordpress-github-updater' );
			} elseif ( isset( $managed[ $directory ] ) ) {
				$reason = __( 'another registration manages this directory', 'wordpress-github-updater' );
			} elseif ( $directories[ $directory ] > 1 ) {
				$reason = __( 'multiple plugin entry points share this directory or a case alias', 'wordpress-github-updater' );
			}
			$choices[ $basename ] = array(
				'name'   => $headers['Name'] ?? $basename,
				'reason' => $reason,
			);
		}
		return $choices;
	}

	/**
	 * Return the native action endpoint for the current administration context.
	 *
	 * @param string $operation Register, remove or check.
	 * @return string
	 */
	private function action_url( string $operation ): string {
		return is_multisite() ? network_admin_url( 'edit.php?action=10t_gu_' . $operation ) : admin_url( 'admin-post.php' );
	}

	/**
	 * Render scoped nonce and action fields for one administrative operation.
	 *
	 * @param string $operation Register, remove or check.
	 * @param string $basename Removal/check identity.
	 */
	private function action_fields( string $operation, string $basename ): void {
		if ( ! is_multisite() ) {
			echo '<input type="hidden" name="action" value="10t_gu_' . esc_attr( $operation ) . '">';
		}
		// Keep core's nonce/referer fields and POST name, but give each repeated form a unique ID.
		$field = wp_nonce_field( Admin_Nonce::action( '10t_gu_' . $operation . ( 'register' !== $operation ? '_' . $basename : '' ) ), '_wpnonce', true, false );
		echo str_replace( 'id="_wpnonce"', 'id="10t-gu-nonce-' . esc_attr( hash( 'sha256', $operation . ':' . $basename ) ) . '"', $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Native escaped nonce markup with escaped replacement ID.
	}

	/**
	 * Derive a notice key bound to the current context, actor and session.
	 *
	 * @return string Notice key bound to site/network, user and login session.
	 */
	private function notice_key(): string {
		return '10t_gu_notice_' . hash( 'sha256', ( is_multisite() ? 'network:' . get_current_network_id() : 'site:' . get_current_blog_id() ) . ':user:' . get_current_user_id() . ':session:' . wp_get_session_token() );
	}

	/**
	 * Render an escaped local result notice.
	 *
	 * @param string $message Plain diagnostic.
	 * @param string $type Success or error.
	 */
	private function notice( string $message, string $type ): void {
		echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * Create the fixed invalid-submission diagnostic.
	 *
	 * @return WP_Error
	 */
	private function invalid_input(): WP_Error {
		return new WP_Error( 'github_updater_invalid_admin_input', __( 'The form contains invalid fields. Refresh the page and select the plugin again.', 'wordpress-github-updater' ) );
	}
}
