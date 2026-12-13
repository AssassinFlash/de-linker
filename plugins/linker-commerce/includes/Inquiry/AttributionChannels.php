<?php
/**
 * First-party source vocabulary published to the browser.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Inquiry;

/** The same classifiers apply at capture and at submission. */
final class AttributionChannels {

	/** Explicit statistics permission for the disclosed 180-day inquiry source. */
	public const CONSENT_VERSION = '1';

	/** Referrer domains shared with the browser channel classifier. */
	public const AI_HOSTS = array(
		'chatgpt'    => array( 'chatgpt.com', 'openai.com' ),
		'perplexity' => array( 'perplexity.ai' ),
		'copilot'    => array( 'copilot.microsoft.com', 'edgeservices.bing.com' ),
		'claude'     => array( 'claude.ai', 'anthropic.com' ),
		'gemini'     => array( 'gemini.google.com' ),
	);

	/** Social platform referrer domains and exact campaign source tokens. */
	public const SOCIAL_HOSTS = array(
		'linkedin'  => array( 'linkedin.com', 'lnkd.in' ),
		'youtube'   => array( 'youtube.com', 'youtu.be' ),
		'facebook'  => array( 'facebook.com', 'fb.com' ),
		'x'         => array( 'x.com', 'twitter.com', 't.co' ),
		'instagram' => array( 'instagram.com' ),
		'tiktok'    => array( 'tiktok.com' ),
		'reddit'    => array( 'reddit.com', 'redd.it' ),
	);
}
