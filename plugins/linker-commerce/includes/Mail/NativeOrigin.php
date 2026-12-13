<?php
/** Native transaction provenance is bound to all frozen send arguments.
 *
 * @package Linker\Commerce
 */

declare(strict_types=1);
namespace Linker\Commerce\Mail;

/**
 * Compatibility entry point for existing landing and registration producers.
 * Message owns the signature input and checks it whenever a job is loaded.
 */
final class NativeOrigin {

	/**
	 * Bind a trusted producer to the original arguments.
	 *
	 * @param Message $message Native message.
	 */
	public static function seal( Message $message ): Message {
		return $message->with_native_seal();
	}

	/**
	 * Check a previously bound message.
	 *
	 * @param Message $message Native message.
	 */
	public static function valid( Message $message ): bool {
		return $message->has_native_seal();
	}
}
