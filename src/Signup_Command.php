<?php

use WP_CLI\CommandWithDBObject;
use WP_CLI\Utils;
use WP_CLI\Fetchers\Signup as SignupFetcher;

/**
 * Manages signups on a multisite installation.
 *
 * ## EXAMPLES
 *
 *     # List signups.
 *     $ wp user signup list
 *     +-----------+------------+---------------------+---------------------+--------+------------------+
 *     | signup_id | user_login | user_email          | registered          | active | activation_key   |
 *     +-----------+------------+---------------------+---------------------+--------+------------------+
 *     | 1         | bobuser    | bobuser@example.com | 2024-03-13 05:46:53 | 1      | 7320b2f009266618 |
 *     | 2         | johndoe    | johndoe@example.com | 2024-03-13 06:24:44 | 0      | 9068d859186cd0b5 |
 *     +-----------+------------+---------------------+---------------------+--------+------------------+
 *
 *     # Activate signup.
 *     $ wp user signup activate 2
 *     Signup 2 activated. Password: bZFSGsfzb9xs
 *     Success: Activated 1 of 1 signups.
 *
 *     # Delete signup.
 *     $ wp user signup delete 3
 *     Signup 3 deleted.
 *     Success: Deleted 1 of 1 signups.
 *
 * @package wp-cli
 */
class Signup_Command extends CommandWithDBObject {

	protected $obj_type = 'signup';

	protected $obj_id_key = 'signup_id';

	protected $obj_fields = [
		'signup_id',
		'user_login',
		'user_email',
		'registered',
		'active',
		'activation_key',
	];

	private $fetcher;

	public function __construct() {
		$this->fetcher = new SignupFetcher();
	}

	/**
	 * Lists signups.
	 *
	 * ## OPTIONS
	 *
	 * [--<field>=<value>]
	 * : Filter the list by a specific field.
	 *
	 * [--field=<field>]
	 * : Prints the value of a single field for each signup.
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific object fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - ids
	 *   - json
	 *   - count
	 *   - yaml
	 * ---
	 *
	 * [--per_page=<per_page>]
	 * : Limits the signups to the given number. Defaults to none.
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each signup:
	 *
	 * * signup_id
	 * * user_login
	 * * user_email
	 * * registered
	 * * active
	 * * activation_key (empty if stored as a hash)
	 *
	 * These fields are optionally available:
	 *
	 * * domain
	 * * path
	 * * title
	 * * activated
	 * * meta
	 * * add_to_blog
	 * * new_role
	 * * blog_id
	 *
	 * ## EXAMPLES
	 *
	 *     # List signup IDs.
	 *     $ wp user signup list --field=signup_id
	 *     1
	 *
	 *     # List all signups.
	 *     $ wp user signup list
	 *     +-----------+------------+---------------------+---------------------+--------+------------------+
	 *     | signup_id | user_login | user_email          | registered          | active | activation_key   |
	 *     +-----------+------------+---------------------+---------------------+--------+------------------+
	 *     | 1         | bobuser    | bobuser@example.com | 2024-03-13 05:46:53 | 1      | 7320b2f009266618 |
	 *     | 2         | johndoe    | johndoe@example.com | 2024-03-13 06:24:44 | 0      | 9068d859186cd0b5 |
	 *     +-----------+------------+---------------------+---------------------+--------+------------------+
	 *
	 * @subcommand list
	 *
	 * @package wp-cli
	 */
	public function list_( $args, $assoc_args ) {
		global $wpdb;

		if ( isset( $assoc_args['fields'] ) ) {
			$assoc_args['fields'] = explode( ',', $assoc_args['fields'] );
		} else {
			$assoc_args['fields'] = $this->obj_fields;
		}

		$signups = array();

		/**
		 * @var string|null $per_page
		 */
		$per_page = Utils\get_flag_value( $assoc_args, 'per_page' );

		$filter_args = array_diff_key(
			$assoc_args,
			array_flip( array( 'fields', 'field', 'format', 'per_page' ) )
		);

		$limit = ( $per_page && empty( $filter_args ) ) ? $wpdb->prepare( 'LIMIT %d', (int) $per_page ) : '';

		$query = "SELECT * FROM $wpdb->signups {$limit}";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared properly above.
		$results = $wpdb->get_results( $query, ARRAY_A );

		if ( $results ) {
			foreach ( $results as $item ) {
				$item = $this->prepare_signup_array( $item );

				// Support features like --active=0, --new_role=administrator, --blog_id=228.
				foreach ( $filter_args as $field => $value ) {
					$item_val   = is_scalar( $item[ $field ] ?? null ) ? (string) $item[ $field ] : '';
					$filter_val = is_scalar( $value ) ? (string) $value : '';
					if ( ! isset( $item[ $field ] ) || $item_val !== $filter_val ) {
						continue 2;
					}
				}

				$signups[] = $item;
			}
		}

		if ( $per_page ) {
			$signups = array_slice( $signups, 0, (int) $per_page );
		}

		$format = Utils\get_flag_value( $assoc_args, 'format', 'table' );

		$formatter = $this->get_formatter( $assoc_args );

		if ( 'ids' === $format ) {
			WP_CLI::line( implode( ' ', wp_list_pluck( $signups, 'signup_id' ) ) );
		} else {
			$formatter->display_items( $signups );
		}
	}

	/**
	 * Gets details about a signup.
	 *
	 * ## OPTIONS
	 *
	 * <signup>
	 * : The signup ID, user login, user email, or activation key.
	 *
	 * [--field=<field>]
	 * : Instead of returning the whole signup, returns the value of a single field.
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific fields. Defaults to all fields.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Get signup.
	 *     $ wp user signup get 1 --field=user_login
	 *     bobuser
	 *
	 *     # Get signup and export to JSON file.
	 *     $ wp user signup get bobuser --format=json > bobuser.json
	 *
	 * @package wp-cli
	 */
	public function get( $args, $assoc_args ) {
		$signup = $this->fetcher->get_check( $this->maybe_hash_key( $args[0] ) );
		$signup = (object) $this->prepare_signup_array( (array) $signup );

		if ( empty( $assoc_args['fields'] ) ) {
			$assoc_args['fields'] = array_keys( (array) $signup );
		}

		$formatter = $this->get_formatter( $assoc_args );

		$formatter->display_items( array( $signup ) );
	}

	/**
	 * Activates one or more signups.
	 *
	 * ## OPTIONS
	 *
	 * <signup>...
	 * : The signup ID, user login, user email, or activation key of the signup(s) to activate.
	 *
	 * ## EXAMPLES
	 *
	 *     # Activate signup.
	 *     $ wp user signup activate 2
	 *     Signup 2 activated. Password: bZFSGsfzb9xs
	 *     Success: Activated 1 of 1 signups.
	 *
	 * @package wp-cli
	 */
	public function activate( $args, $assoc_args ) {
		$signups = $this->fetcher->get_many( array_map( [ $this, 'maybe_hash_key' ], $args ) );

		$successes = 0;
		$errors    = 0;

		foreach ( $signups as $signup ) {
			$result = $this->activate_signup( $signup );

			if ( is_wp_error( $result ) ) {
				WP_CLI::warning( "Failed activating signup {$signup->signup_id}." );
				++$errors;
			} else {
				WP_CLI::log( "Signup {$signup->signup_id} activated. Password: {$result['password']}" );
				++$successes;
			}
		}

		Utils\report_batch_operation_results( 'signup', 'activate', count( $args ), $successes, $errors );
	}

	/**
	 * Deletes one or more signups.
	 *
	 * ## OPTIONS
	 *
	 * [<signup>...]
	 * : The signup ID, user login, user email, or activation key of the signup(s) to delete.
	 *
	 * [--all]
	 * : If set, all signups will be deleted.
	 *
	 * ## EXAMPLES
	 *
	 *     # Delete signup.
	 *     $ wp user signup delete 3
	 *     Signup 3 deleted.
	 *     Success: Deleted 1 of 1 signups.
	 *
	 * @package wp-cli
	 */
	public function delete( $args, $assoc_args ) {
		$count = count( $args );

		$all = Utils\get_flag_value( $assoc_args, 'all', false );

		if ( ( 0 < $count && true === $all ) || ( 0 === $count && true !== $all ) ) {
			WP_CLI::error( 'You need to specify either one or more signups or provide the --all flag.' );
		}

		if ( true === $all ) {
			if ( ! $this->delete_all_signups() ) {
				WP_CLI::error( 'Error deleting signups.' );
			}

			WP_CLI::success( 'Deleted all signups.' );
			WP_CLI::halt( 0 );
		}

		$signups = $this->fetcher->get_many( array_map( [ $this, 'maybe_hash_key' ], $args ) );

		$successes = 0;
		$errors    = 0;

		foreach ( $signups as $signup ) {
			if ( $this->delete_signup( $signup ) ) {
				WP_CLI::log( "Signup {$signup->signup_id} deleted." );
				++$successes;
			} else {
				WP_CLI::warning( "Failed deleting signup {$signup->signup_id}." );
				++$errors;
			}
		}

		Utils\report_batch_operation_results( 'signup', 'delete', $count, $successes, $errors );
	}

	/**
	 * Hashes the given argument if it is the plain text key of a signup with a hashed activation key.
	 *
	 * @param string $arg Signup ID, user login, user email, or activation key.
	 * @return string The hashed activation key if it matches a signup; otherwise the unchanged argument.
	 */
	private function maybe_hash_key( $arg ) {
		if ( function_exists( 'wp_fast_hash' ) && ! $this->fetcher->get( $arg ) ) {
			$hash = wp_fast_hash( $arg );

			if ( $this->fetcher->get( $hash ) ) {
				return $hash;
			}
		}

		return $arg;
	}

	/**
	 * Checks whether an activation key is stored as a hash, as is the case for signups created in WordPress 7.3+.
	 *
	 * @param string $key Activation key as stored in the database.
	 * @return bool
	 */
	private function is_hashed_key( $key ) {
		return 0 === strpos( $key, '$generic$' );
	}

	/**
	 * Activates signup.
	 *
	 * @param object{signup_id: int|string, activation_key: string} $signup
	 * @return array{password: string}|WP_Error
	 */
	private function activate_signup( $signup ) {
		global $wpdb;

		if ( ! $this->is_hashed_key( $signup->activation_key ) ) {
			return wpmu_activate_signup( $signup->activation_key );
		}

		// The plain text key cannot be recovered from its hash, so temporarily swap in a
		// random key in the pre-7.3 format, which WordPress continues to accept.
		$where = array( 'signup_id' => $signup->signup_id );
		$key   = bin2hex( random_bytes( 8 ) );

		$wpdb->update( $wpdb->signups, array( 'activation_key' => $key ), $where );

		try {
			return wpmu_activate_signup( $key );
		} finally {
			$wpdb->update( $wpdb->signups, array( 'activation_key' => $signup->activation_key ), $where );
		}
	}

	/**
	 * Deletes signup.
	 *
	 * @param object{signup_id: int|string} $signup
	 * @return bool True if success; otherwise false.
	 */
	private function delete_signup( $signup ) {
		global $wpdb;

		$signup_id = $signup->signup_id;

		$result = $wpdb->delete( $wpdb->signups, array( 'signup_id' => $signup_id ), array( '%d' ) );

		return $result ? true : false;
	}

	/**
	 * Deletes all signup.
	 *
	 * @return bool True if success; otherwise false.
	 */
	private function delete_all_signups() {
		global $wpdb;

		$results = $wpdb->query( 'DELETE FROM ' . $wpdb->signups );

		return $results ? true : false;
	}

	/**
	 * Prepare a signup item by extracting meta properties.
	 *
	 * @param array<string, mixed> $item Signup array item.
	 * @return array<string, mixed> Prepared signup array item.
	 */
	private function prepare_signup_array( array $item ) {
		// A hashed key cannot be used to activate the signup, so there is no point in displaying it.
		if ( is_string( $item['activation_key'] ) && $this->is_hashed_key( $item['activation_key'] ) ) {
			$item['activation_key'] = '';
		}

		if ( ! empty( $item['meta'] ) && is_string( $item['meta'] ) ) {
			$meta_data = maybe_unserialize( $item['meta'] );
			if ( is_array( $meta_data ) ) {
				foreach ( $meta_data as $meta_key => $meta_value ) {
					if ( ! isset( $item[ $meta_key ] ) ) {
						$item[ $meta_key ] = $meta_value;
					}
				}

				if ( isset( $meta_data['add_to_blog'] ) && ! isset( $item['blog_id'] ) ) {
					$item['blog_id'] = $meta_data['add_to_blog'];
				} elseif ( isset( $meta_data['blog_id'] ) && ! isset( $item['add_to_blog'] ) ) {
					$item['add_to_blog'] = $meta_data['blog_id'];
				}
			}
		}

		return $item;
	}
}
