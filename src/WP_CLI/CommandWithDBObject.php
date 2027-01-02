<?php

namespace WP_CLI;

use WP_CLI;
use WP_CLI_Command;
use WP_CLI\Utils;
use WP_Error;

/**
 * Base class for WP-CLI commands that deal with database objects.
 *
 * @package wp-cli
 */
abstract class CommandWithDBObject extends WP_CLI_Command {

	/**
	 * Whether comment counting deferral was started by this class and not yet flushed.
	 *
	 * @var bool
	 */
	private static $deferred_comment_counting_active = false;

	/**
	 * Whether the shutdown flush callback has been registered.
	 *
	 * @var bool
	 */
	private static $deferred_comment_shutdown_registered = false;

	/**
	 * Flushes deferred comment counting if PHP shuts down mid-batch (e.g. via wp_die() or exit()).
	 *
	 * @return void
	 */
	public static function flush_deferred_comment_counting() {
		if ( self::$deferred_comment_counting_active ) {
			self::$deferred_comment_counting_active = false;
			wp_defer_comment_counting( false );
		}
	}

	/**
	 * Number of objects that list commands load from the database at a time.
	 */
	const LIST_CHUNK_SIZE = 500;

	/**
	 * @var string $object_type WordPress' expected name for the object.
	 */
	protected $obj_type;

	/**
	 * @var string $obj_id_key Key representing object's PK field in db.
	 */
	protected $obj_id_key = 'ID';

	/**
	 * @var array $obj_fields Default fields to display for each object.
	 */
	protected $obj_fields;

	/**
	 * Create a given database object.
	 * Exits with status.
	 *
	 * @param array    $args       Arguments passed to command. Generally unused.
	 * @param array    $assoc_args Parameters passed to command to be passed to callback.
	 * @param callable $callback   Function used to create object.
	 */
	protected function _create( $args, $assoc_args, $callback ) {
		unset( $assoc_args[ $this->obj_id_key ] );

		$obj_id = $callback( $assoc_args );

		if ( is_wp_error( $obj_id ) ) {
			WP_CLI::error( $obj_id );
		}

		if ( Utils\get_flag_value( $assoc_args, 'porcelain' ) ) {
			WP_CLI::line( $obj_id );
		} else {
			WP_CLI::success( "Created {$this->obj_type} {$obj_id}." );
		}
	}

	/**
	 * Update a given database object.
	 * Exits with status.
	 *
	 * @param array    $args       Collection of one or more object ids to update.
	 * @param array    $assoc_args Fields => values to update on each object.
	 * @param callable $callback   Function used to update object.
	 */
	protected function _update( $args, $assoc_args, $callback ) {
		$status = 0;

		if ( empty( $assoc_args ) ) {
			WP_CLI::error( 'Need some fields to update.' );
		}

		$is_batch            = count( $args ) > 1;
		$defer_term_counting = (bool) Utils\get_flag_value( $assoc_args, 'defer-term-counting' );
		if ( $defer_term_counting ) {
			wp_defer_term_counting( true );
		}

		$did_defer_comments = false;
		if ( $is_batch && ! wp_defer_comment_counting() ) {
			wp_defer_comment_counting( true );
			$did_defer_comments                     = true;
			self::$deferred_comment_counting_active = true;
			if ( ! self::$deferred_comment_shutdown_registered ) {
				self::$deferred_comment_shutdown_registered = true;
				register_shutdown_function( [ __CLASS__, 'flush_deferred_comment_counting' ] );
			}
		}

		$field_names = array_keys( array_diff_key( $assoc_args, array_flip( [ 'defer-term-counting', 'skip-email' ] ) ) );

		try {
			foreach ( $args as $obj_id ) {
				$before = $this->get_object_field_values( $obj_id, $field_names );
				$params = array_merge( $assoc_args, [ $this->obj_id_key => $obj_id ] );
				$result = $callback( $params );

				$success_msg = "Updated {$this->obj_type} {$obj_id}.";
				if ( ! is_wp_error( $result ) && null !== $before ) {
					$after = $this->get_object_field_values( $obj_id, $field_names );
					if ( $before === $after ) {
						$success_msg = "No fields changed for {$this->obj_type} {$obj_id}.";
					}
				}

				$status = $this->success_or_failure(
					$this->wp_error_to_resp(
						$result,
						$success_msg
					)
				);
			}
		} finally {
			if ( $did_defer_comments ) {
				wp_defer_comment_counting( false );
				self::$deferred_comment_counting_active = false;
			}

			if ( $defer_term_counting ) {
				wp_defer_term_counting( false );
			}
		}

		WP_CLI::halt( $status );
	}

	/**
	 * Fetch current values for comparable fields of an object to detect no-op updates.
	 *
	 * Subclasses may override this to return an associative map of field => string value
	 * when all supplied fields can be reliably compared before and after update, or null
	 * when comparison is not applicable.
	 *
	 * @param int|string $obj_id Object ID.
	 * @param string[]   $fields Field names being updated.
	 * @return array<string, string>|null
	 */
	protected function get_object_field_values( $obj_id, array $fields ) {
		return null;
	}

	/**
	 * Validate associative arguments passed to an update command against known fields.
	 *
	 * Warns on unrecognized parameters and errors when no recognized fields are provided.
	 *
	 * @param array<string, mixed> $assoc_args     Associative arguments passed to the command.
	 * @param string[]             $allowed_fields Recognized field names for this entity.
	 * @param string[]             $control_flags  Non-field command control flags.
	 * @return void
	 */
	protected function validate_update_fields( array $assoc_args, array $allowed_fields, array $control_flags = [] ) {
		/**
		 * Filters the list of recognized fields for a WP-CLI entity update command.
		 *
		 * @param string[] $allowed_fields Recognized field names.
		 */
		$allowed_fields = (array) apply_filters( "wp_cli_{$this->obj_type}_update_fields", $allowed_fields );

		$field_args = array_diff_key( $assoc_args, array_flip( $control_flags ) );

		if ( empty( $field_args ) ) {
			WP_CLI::error( 'Need some fields to update.' );
		}

		$allowed_lookup = array_flip(
			array_map(
				static function ( $field ) {
					return is_scalar( $field ) ? (string) $field : '';
				},
				$allowed_fields
			)
		);

		$recognized   = [];
		$unrecognized = [];

		foreach ( array_keys( $field_args ) as $key ) {
			if ( isset( $allowed_lookup[ $key ] ) ) {
				$recognized[] = $key;
			} else {
				$unrecognized[] = $key;
			}
		}

		foreach ( $unrecognized as $key ) {
			WP_CLI::warning( sprintf( "Unrecognized parameter '--%s'.", $key ) );
		}

		if ( empty( $recognized ) ) {
			WP_CLI::error( 'No valid fields provided to update.' );
		}
	}

	/**
	 * Transforms arguments with '__' from CSV into expected arrays
	 *
	 * @param array $assoc_args
	 * @return array
	 */
	protected static function process_csv_arguments_to_arrays( $assoc_args ) {
		foreach ( $assoc_args as $k => $v ) {
			if ( false !== strpos( $k, '__' ) ) {
				$assoc_args[ $k ] = explode( ',', $v );
			}
		}
		return $assoc_args;
	}

	/**
	 * Delete a given database object.
	 * Exits with status.
	 *
	 * @param array $args Collection of one or more object ids to delete.
	 * @param array $assoc_args Any arguments needed for the callback function.
	 * @param callable $callback Function used to delete object.
	 */
	protected function _delete( $args, $assoc_args, $callback ) {
		$status              = 0;
		$defer_term_counting = (bool) Utils\get_flag_value( $assoc_args, 'defer-term-counting' );

		if ( $defer_term_counting ) {
			wp_defer_term_counting( true );
		}

		$did_defer_comments = false;
		if ( ! empty( $args ) && ! wp_defer_comment_counting() ) {
			wp_defer_comment_counting( true );
			$did_defer_comments                     = true;
			self::$deferred_comment_counting_active = true;
			if ( ! self::$deferred_comment_shutdown_registered ) {
				self::$deferred_comment_shutdown_registered = true;
				register_shutdown_function( [ __CLASS__, 'flush_deferred_comment_counting' ] );
			}
		}

		try {
			foreach ( $args as $obj_id ) {
				$result = $callback( $obj_id, $assoc_args );
				$status = $this->success_or_failure( $result );
			}
		} finally {
			if ( $did_defer_comments ) {
				wp_defer_comment_counting( false );
				self::$deferred_comment_counting_active = false;
			}

			if ( $defer_term_counting ) {
				wp_defer_term_counting( false );
			}
		}

		WP_CLI::halt( $status );
	}

	/**
	 * Format callback response to consistent format.
	 *
	 * @param WP_Error|true $response Response from CRUD callback.
	 * @param string        $success_msg
	 * @return array
	 */
	protected function wp_error_to_resp( $response, $success_msg ) {
		return is_wp_error( $response )
			? [ 'error', $response->get_error_message() ]
			: [ 'success', $success_msg ];
	}

	/**
	 * Display success or warning based on response; return proper exit code.
	 *
	 * @param array $response Formatted from a CRUD callback.
	 * @return int $status
	 */
	protected function success_or_failure( $response ) {
		list( $type, $msg ) = $response;

		if ( 'success' === $type ) {
			WP_CLI::success( $msg );
			$status = 0;
		} else {
			WP_CLI::warning( $msg );
			$status = 1;
		}

		return $status;
	}

	/**
	 * Get Formatter object based on supplied parameters.
	 *
	 * @param array $assoc_args Parameters passed to command. Determines formatting.
	 * @return Formatter
	 */
	protected function get_formatter( &$assoc_args ) {

		if ( ! empty( $assoc_args['fields'] ) ) {
			if ( is_string( $assoc_args['fields'] ) ) {
				$fields = explode( ',', $assoc_args['fields'] );
			} else {
				$fields = $assoc_args['fields'];
			}
		} else {
			$fields = $this->obj_fields;
		}
		return new Formatter( $assoc_args, $fields, $this->obj_type );
	}

	/**
	 * Free the memory held by the in-process object cache.
	 *
	 * List commands call this after each chunk of objects. Persistent object
	 * caches are left alone unless they can flush their in-process part only.
	 */
	protected static function clear_runtime_object_cache() {
		if ( function_exists( 'wp_cache_flush_runtime' ) && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		} elseif ( ! wp_using_ext_object_cache() ) {
			wp_cache_flush();
		}
	}
}
