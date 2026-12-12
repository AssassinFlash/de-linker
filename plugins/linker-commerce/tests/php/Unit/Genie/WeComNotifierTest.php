<?php
/**
 * Post-response notification guardrails.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Tests\Unit\Genie;

use Linker\Commerce\Genie\WeComClient;
use Linker\Commerce\Genie\WeComNotifier;
use Linker\Commerce\Mail\TestMode;
use WP_Mock;
use WP_Mock\Tools\TestCase;

/**
 * Verify channel isolation and post-response registration.
 *
 * @covers \Linker\Commerce\Genie\WeComNotifier
 */
final class WeComNotifierTest extends TestCase {
	/** No WeCom account means no lookup, scheduled task or transport. */
	public function test_missing_credentials_leave_the_mail_pipeline_alone(): void {
		WP_Mock::userFunction( 'get_option', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'as_schedule_single_action', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'wp_safe_remote_post', array( 'times' => 0 ) );
		$notifier = new WeComNotifier( new WeComClient( array() ) );
		$notifier->received( 31, 'contact' );
		$notifier->delivered( 31, false );
		$notifier->retry( 31 );
		$this->assertConditionsMet();
	}

	/** A test mailbox must also silence the independent notification channel. */
	public function test_test_mode_mutes_both_fast_and_retry_paths(): void {
		WP_Mock::userFunction(
			'get_option',
			array(
				'args'   => array( TestMode::OPTION, '' ),
				'return' => 'test@example.test',
			)
		);
		WP_Mock::userFunction( 'sanitize_email', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'is_email', array( 'return' => true ) );
		WP_Mock::userFunction( 'wp_safe_remote_post', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'as_schedule_single_action', array( 'times' => 0 ) );
		WP_Mock::userFunction( 'wc_get_order', array( 'times' => 0 ) );
		$notifier = new WeComNotifier( new WeComClient( array( 'WEBHOOK_URL' => 'https://qyapi.weixin.qq.com/cgi-bin/webhook/send?key=fixture' ) ) );
		$notifier->received( 31, 'contact' );
		$notifier->delivered( 31, true );
		$notifier->authorized( 31 );
		$notifier->retry( 31 );
		$this->assertConditionsMet();
	}
}
