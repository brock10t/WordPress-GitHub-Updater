<?php
/** Ephemeral checked view data, never an installation permit. @package TenTGitHubUpdater */
namespace TenT\GitHubUpdater\Installation;
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Escape raw package headers in future views; no protected path survives here. */
final readonly class Review_Result {
	public function __construct( public Review_Record $review, public Package_Discovery $package ) {}
}
