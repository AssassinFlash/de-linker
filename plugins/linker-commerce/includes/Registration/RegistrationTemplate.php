<?php
/**
 * Contract shared by the team and customer registration templates.
 *
 * @package Linker\Commerce
 */

declare( strict_types = 1 );

namespace Linker\Commerce\Registration;

use Linker\Commerce\Mail\Message;
use WP_User;

/** A registration preview captures the native template without sending it. */
interface RegistrationTemplate {

	/**
	 * Purpose recorded when the account was created.
	 *
	 * @return 'team'|'received'
	 */
	public function registration_kind(): string;

	/**
	 * Capture the original recipient and language, with typed slots for the team.
	 *
	 * @param WP_User              $user   Original account.
	 * @param array<string,string> $values Validated business fields.
	 * @param string               $locale Customer locale.
	 * @param array<string,string> $tokens Preview markers.
	 */
	public function registration_preview( WP_User $user, array $values, string $locale, array $tokens ): ?Message;
}
