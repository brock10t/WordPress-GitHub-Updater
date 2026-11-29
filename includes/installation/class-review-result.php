<?php
/**
 * Ephemeral checked view data, never an installation permit.
 *
 * @package TenTGitHubUpdater
 */

namespace TenT\GitHubUpdater\Installation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Escape raw package headers in future views; no protected path survives here. */
final readonly class Review_Result {
	/**
	 * Pair the actor-bound review with inspected package metadata.
	 *
	 * @param Review_Record     $review Review for the current operation.
	 * @param Package_Discovery $package Selected package, metadata or native package request.
	 */
	public function __construct( public Review_Record $review, public Package_Discovery $package ) {}
}
