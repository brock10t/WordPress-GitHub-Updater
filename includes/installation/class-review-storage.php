<?php
/**
 * Coordinated persistence and single-use removal of installation reviews.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

use TenT\GitHubUpdater\Registry\Registry_Lock;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stable primary/cooperative writers required; never an installation authorization. */
final class Review_Storage {
	public function __construct( private readonly Registry_Lock $lock = new Registry_Lock() ) {}

	/** Issue a fresh token on every preview write; stored/consumed tokens cannot be resubmitted. */
	public function issue( Release_Discovery $release, Package_Discovery $package, string $sha256 ): Review_Record|WP_Error {
		return $this->locked( function ( string $key ) use ( $release, $package, $sha256 ) {
			$record = Review_Record::issue( $release, $package, $sha256 );
			if ( $record instanceof WP_Error ) {
				return $record;
			}
			$old = $this->read( $key );
			if ( $old instanceof WP_Error ) {
				return $old;
			}
			if ( ! $this->owned( $key ) || ! $record->is_current() ) {
				return $this->error( 'ownership' );
			}
			$data = $record->to_array();
			if ( is_multisite() ) {
				update_site_option( $key, $data );
			} else {
				update_option( $key, $data, false );
			}
			$this->refresh( $key );
			$stored = $this->read( $key );
			return $stored instanceof Review_Record && $stored->to_array() === $data ? $record : $this->error( 'write' );
		} );
	}

	/** Load for review; native capabilities/nonces and escaped views belong to callers. */
	public function get(): Review_Record|WP_Error {
		return $this->locked( fn( string $key ) => $this->current( $key ) );
	}

	/** Remove before returning; replay/mismatched/expired/uncertain state never returns a record. */
	public function consume( string $token ): Review_Record|WP_Error {
		return $this->locked( function ( string $key ) use ( $token ) {
			$record = $this->current( $key );
			if ( $record instanceof WP_Error ) {
				return $record;
			}
			if ( ! $record->matches_token( $token ) ) {
				return $this->error( 'token' );
			}
			$deleted = $this->remove( $key );
			return $deleted instanceof WP_Error ? $deleted : $record;
		} );
	}

	private function current( string $key ): Review_Record|WP_Error {
		$record = $this->read( $key );
		if ( null === $record ) {
			return $this->error( 'missing' );
		}
		if ( $record instanceof WP_Error ) {
			return $record;
		}
		if ( $record->to_array()['expires_at'] <= time() ) {
			$deleted = $this->remove( $key );
			return $deleted instanceof WP_Error ? $deleted : $this->error( 'expired' );
		}
		return $record->is_current() ? $record : $this->error( 'binding' );
	}

	private function remove( string $key ): true|WP_Error {
		if ( ! $this->owned( $key ) ) {
			return $this->error( 'ownership' );
		}
		$deleted = is_multisite() ? delete_site_option( $key ) : delete_option( $key );
		$this->refresh( $key );
		return $deleted && null === $this->read( $key ) ? true : $this->error( 'delete' );
	}

	/** Refresh after acquisition/readback; never trust an earlier missing-option snapshot. */
	private function refresh( string $key ): void {
		if ( is_multisite() ) {
			$id = get_current_network_id();
			wp_cache_delete( $id . ':' . $key, 'site-options' );
			wp_cache_delete( $id . ':notoptions', 'site-options' );
		} else {
			wp_cache_delete( $key, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
		}
	}

	/** Null means absent only; malformed false/scalar/object records fail closed. */
	private function read( string $key ): Review_Record|WP_Error|null {
		$missing = new \stdClass();
		$raw = is_multisite() ? get_site_option( $key, $missing ) : get_option( $key, $missing );
		if ( $raw === $missing ) {
			return null;
		}
		return is_array( $raw ) ? Review_Record::from_array( $raw ) : $this->error( 'invalid' );
	}

	private function key(): string|WP_Error {
		$id = get_current_user_id();
		$scope = is_multisite() ? get_current_network_id() : get_current_blog_id();
		if ( ! is_int( $id ) || $id <= 0 || ! is_int( $scope ) || $scope <= 0 ) {
			return $this->error( 'binding' );
		}
		return '10t_gu_review_v1_' . ( is_multisite() ? 'network_' : 'site_' ) . $scope . '_user_' . $id;
	}

	private function owned( string $key ): bool {
		return $this->key() === $key && $this->lock->is_owned();
	}

	private function locked( callable $operation ): mixed {
		$key = $this->key();
		if ( $key instanceof WP_Error ) {
			return $key;
		}
		$result = $this->lock->run( function () use ( $key, $operation ) {
			if ( ! $this->owned( $key ) ) {
				return $this->error( 'ownership' );
			}
			$this->refresh( $key );
			$result = $operation( $key );
			return $this->owned( $key ) ? $result : $this->error( 'ownership' );
		} );
		return $result instanceof Review_Record && ! $result->is_current() ? $this->error( 'binding' ) : $result;
	}

	private function error( string $code ): WP_Error {
		return new WP_Error( 'github_updater_install_review_' . $code, __( 'The installation review is unavailable, changed, expired or could not be safely saved or consumed. Inspect the repository again before confirming; an earlier operation may already have consumed its review.', 'wordpress-github-updater' ) );
	}
}
