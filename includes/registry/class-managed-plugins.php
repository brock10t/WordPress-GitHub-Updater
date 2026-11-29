<?php
/**
 * Read-only identity resolution for persisted and built-in managed plugins.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Registry;

use TenT\GitHubUpdater\GitHub\Repository;
use WP_Error;
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
require_once __DIR__ . '/class-self-registration.php';

/** Never saves a synthetic self record or repairs conflicting storage. */
final class Managed_Plugins {
	/**
	 * Initialize managed plugins state and concrete dependencies.
	 *
	 * @param Registry          $registry Registry for the current operation.
	 * @param Installed_Plugins $installed Installed-plugin discovery or installed-tree selection.
	 */
	public function __construct( private readonly Registry $registry = new Registry(), private readonly Installed_Plugins $installed = new Installed_Plugins() ) {}

	/**
	 * Resolve the built-in identity alongside the validated stored registry snapshot.
	 *
	 * @return array<string, Registration>|WP_Error Built-in ownership plus the validated stored snapshot.
	 */
	public function all(): array|WP_Error {
		$records = $this->registry->all();
		if ( $records instanceof WP_Error ) {
			return $records; }
		$self = Self_Registration::get();
		foreach ( $records as $record ) {
			$repository = Repository::from_url( $record->repository_url );
			if ( $repository instanceof WP_Error ) {
				return $repository; }
			if ( strtolower( $record->plugin_slug ) === $self->plugin_slug || $repository->url === $self->repository_url ) {
				return new WP_Error( 'github_updater_self_identity_conflict', __( 'A stored registration conflicts with the updater’s built-in identity. Remove that registration explicitly before retrying. Installed code was not changed.', 'wordpress-github-updater' ) );
			}
		}
		$records[ $self->plugin_basename ] = $self;
		return $records;
	}

	/**
	 * Resolve an exact current identity without persisting a synthetic record.
	 *
	 * @param string $basename Exact installed identity.
	 * @return Registration|WP_Error
	 */
	public function get( string $basename ): Registration|WP_Error {
		$records = $this->all();
		if ( $records instanceof WP_Error ) {
			return $records; }
		return $records[ $basename ] ?? $this->registry->get( $basename );
	}

	/**
	 * Current prerequisites, not persisted eligibility or package approval.
	 *
	 * @param string $basename Exact installed plugin basename.
	 * @return true|WP_Error Validated result or operation outcome.
	 */
	public function check_update_uri( string $basename ): true|WP_Error {
		$record = $this->get( $basename );
		if ( $record instanceof WP_Error ) {
			return $record; }
		if ( Self_Registration::get()->plugin_basename !== $basename ) {
			return $this->registry->check_update_uri( $basename ); }
		$headers = $this->installed->get( $basename );
		if ( $headers instanceof WP_Error ) {
			return $headers; }
		foreach ( $this->installed->all() as $other => $unused ) {
			if ( $other !== $basename && strtolower( dirname( $other ) ) === strtolower( $record->plugin_slug ) ) {
				return new WP_Error( 'github_updater_plugin_directory_conflict', __( 'The updater directory contains another plugin entry point. Resolve that conflict before updating.', 'wordpress-github-updater' ) );
			}
		}
		$repository = Repository::from_url( $record->repository_url );
		return $repository instanceof WP_Error ? $repository : Update_URI::check( $headers, $repository );
	}
}
