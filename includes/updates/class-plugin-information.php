<?php
/**
 * Native details for explicitly managed plugins.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Updates;

use TenT\GitHubUpdater\Registry\Installed_Plugins;
use TenT\GitHubUpdater\Registry\Registry;
use TenT\GitHubUpdater\Registry\Managed_Plugins;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Prevent managed details from falling back to an unrelated WordPress.org slug. */
final class Plugin_Information {
	/**
	 * Metadata adapter owns fresh readiness, selection and changed-snapshot checks.
	 *
	 * @param Registry          $registry Registry for the current operation.
	 * @param Installed_Plugins $installed Installed-plugin discovery or installed-tree selection.
	 * @param Update_Metadata   $metadata Metadata for the current operation.
	 */
	public function __construct(
		private readonly Registry $registry = new Registry(),
		private readonly Installed_Plugins $installed = new Installed_Plugins(),
		private readonly Update_Metadata $metadata = new Update_Metadata()
	) {}

	/**
	 * Native plugin-information UI is an administration component.
	 */
	public function register_hooks(): void {
		add_filter( 'plugins_api', array( $this, 'information' ), PHP_INT_MAX, 3 );
	}

	/**
	 * Unrelated API actions/slugs preserve their exact existing response.
	 * Managed failures must be non-false to prevent WordPress.org fallback.
	 * No remote HTML, inferred compatibility claims or new installation action.
	 *
	 * @param mixed $result Native or scoped consumer result.
	 * @param mixed $action Operation-specific native nonce or handler action.
	 * @param mixed $args Original native operation arguments.
	 * @return mixed Existing response, fixed error or native details object.
	 */
	public function information( mixed $result, mixed $action, mixed $args ): mixed {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! is_string( $args->slug ?? null ) ) {
			return $result;
		}
		$records = $this->managed()->all();
		if ( $records instanceof WP_Error ) {
			return $this->unavailable();
		}
		$record = null;
		foreach ( $records as $candidate ) {
			if ( $candidate->plugin_slug === $args->slug ) {
				if ( null !== $record ) {
					return $this->unavailable();
				}
				$record = $candidate;
			}
		}
		if ( null === $record ) {
			return $result;
		}
		$headers = $this->installed->get( $record->plugin_basename );
		if ( $headers instanceof WP_Error ) {
			return $this->unavailable();
		}
		$update = $this->metadata->update( false, $headers, $record->plugin_basename, array() );
		if ( ! is_array( $update ) || ! is_string( $update['version'] ?? null ) ) {
			return $this->unavailable();
		}
		// Do not attach another repository's metadata if registration changed mid-check.
		$current = $this->managed()->get( $record->plugin_basename );
		if ( $current instanceof WP_Error || $current->to_array() !== $record->to_array() ) {
			return $this->unavailable();
		}
		$name = $headers['Name'] ?? '';
		$name = is_string( $name ) && '' !== $name ? $name : $record->plugin_slug;
		return (object) array(
			'name'          => esc_html( $name ),
			'slug'          => $record->plugin_slug,
			'version'       => $update['version'],
			'author'        => '',
			'homepage'      => $record->repository_url,
			'external'      => true,
			// Upgrading stays in the installed-plugin flow; this is not a new-install offer.
			'download_link' => '',
			'sections'      => array(
				'description' => '<p>' . esc_html__( 'This installed plugin is managed from a public GitHub repository. Package identity and declared runtime requirements are checked when an update is attempted.', 'wordpress-github-updater' ) . '</p>',
				'changelog'   => '<p><a href="' . esc_url( $record->repository_url . '/releases' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View published releases on GitHub', 'wordpress-github-updater' ) . '</a></p>',
			),
		);
	}

	/**
	 * Fixed copy only; never leak a raw remote error through the native modal.
	 *
	 * @return WP_Error Validated result or operation outcome.
	 */
	private function unavailable(): WP_Error {
		return new WP_Error( 'github_updater_plugin_information_unavailable', __( 'Current details for this managed GitHub plugin could not be verified. Review its registration and update-check status before retrying.', 'wordpress-github-updater' ) );
	}
	/**
	 * Resolve built-in ownership without persisting a normal registration.
	 *
	 * @return Managed_Plugins Validated result or operation outcome.
	 */
	private function managed(): Managed_Plugins {
		require_once dirname( __DIR__ ) . '/registry/class-managed-plugins.php';
		return new Managed_Plugins( $this->registry );
	}
}
