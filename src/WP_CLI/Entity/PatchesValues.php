<?php

namespace WP_CLI\Entity;

use Exception;

/**
 * Helpers for commands that patch a value and need to know whether it changed.
 *
 * @package wp-cli
 */
trait PatchesValues {

	/**
	 * Copy a value, including the objects nested in it.
	 *
	 * The traverser changes objects in place, so the original would change as well without a copy.
	 *
	 * @param mixed $value Value to copy.
	 *
	 * @return mixed
	 */
	private function copy_value( $value ) {
		try {
			return unserialize( serialize( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		} catch ( Exception $exception ) {
			// A filter can add values that can't be serialized, such as closures.
			return is_object( $value ) ? clone $value : $value;
		}
	}

	/**
	 * Check whether two values are stored in the same way.
	 *
	 * @param mixed $first  First value.
	 * @param mixed $second Second value.
	 *
	 * @return bool
	 */
	private function is_same_value( $first, $second ) {
		if ( $first === $second ) {
			return true;
		}

		try {
			return serialize( $first ) === serialize( $second ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		} catch ( Exception $exception ) {
			return false;
		}
	}
}
