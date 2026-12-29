<?php

use WP_CLI\CommandWithDBObject;
use WP_CLI\Fetchers\Comment as CommentFetcher;
use WP_CLI\Utils;

/**
 * Creates, updates, deletes, and moderates comments.
 *
 * ## EXAMPLES
 *
 *     # Create a new comment.
 *     $ wp comment create --comment_post_ID=15 --comment_content="hello blog" --comment_author="wp-cli"
 *     Success: Created comment 932.
 *
 *     # Update an existing comment.
 *     $ wp comment update 123 --comment_author='That Guy'
 *     Success: Updated comment 123.
 *
 *     # Delete an existing comment.
 *     $ wp comment delete 1337 --force
 *     Success: Deleted comment 1337.
 *
 *     # Trash all spam comments.
 *     $ wp comment delete $(wp comment list --status=spam --format=ids)
 *     Success: Trashed comment 264.
 *     Success: Trashed comment 262.
 *
 *     # Create a note for a block (WordPress 6.9+).
 *     $ wp comment create --comment_post_ID=15 --comment_content="This block needs revision" --comment_author="editor" --comment_type="note"
 *     Success: Created comment 945.
 *
 *     # List notes for a specific post (WordPress 6.9+).
 *     $ wp comment list --type=note --post_id=15
 *     +------------+---------------------+----------------------------------+
 *     | comment_ID | comment_date        | comment_content                  |
 *     +------------+---------------------+----------------------------------+
 *     | 945        | 2024-11-10 14:30:00 | This block needs revision        |
 *     +------------+---------------------+----------------------------------+
 *
 *     # Reply to a note (WordPress 6.9+).
 *     $ wp comment create --comment_post_ID=15 --comment_content="Updated per feedback" --comment_author="editor" --comment_type="note" --comment_parent=945
 *     Success: Created comment 946.
 *
 *     # Resolve a note by adding a comment with status meta (WordPress 6.9+).
 *     $ wp comment create --comment_post_ID=15 --comment_content="Resolving" --comment_author="editor" --comment_type="note" --comment_parent=945 --porcelain
 *     947
 *     $ wp comment meta add 947 _wp_note_status resolved
 *     Success: Added custom field.
 *
 *     # Reopen a resolved note (WordPress 6.9+).
 *     $ wp comment create --comment_post_ID=15 --comment_content="Reopening for further review" --comment_author="editor" --comment_type="note" --comment_parent=945 --porcelain
 *     948
 *     $ wp comment meta add 948 _wp_note_status reopen
 *     Success: Added custom field.
 *
 * @package wp-cli
 */
class Comment_Command extends CommandWithDBObject {

	protected $obj_type   = 'comment';
	protected $obj_id_key = 'comment_ID';
	protected $obj_fields = [
		'comment_ID',
		'comment_post_ID',
		'comment_date',
		'comment_approved',
		'comment_author',
		'comment_author_email',
	];

	private $fetcher;

	public function __construct() {
		$this->fetcher = new CommentFetcher();
	}

	/**
	 * Creates a new comment.
	 *
	 * ## OPTIONS
	 *
	 * [--comment_agent=<comment_agent>]
	 * : The HTTP user agent of the comment author.
	 *
	 * [--comment_approved=<comment_approved>]
	 * : Whether the comment has been approved. Default 1.
	 *
	 * [--comment_author=<comment_author>]
	 * : The name of the author of the comment.
	 *
	 * [--comment_author_email=<comment_author_email>]
	 * : The email address of the comment author.
	 *
	 * [--comment_author_IP=<comment_author_IP>]
	 * : The IP address of the comment author.
	 *
	 * [--comment_author_url=<comment_author_url>]
	 * : The URL address of the comment author.
	 *
	 * [--comment_content=<comment_content>]
	 * : The content of the comment.
	 *
	 * [--comment_date=<yyyy-mm-dd-hh-ii-ss>]
	 * : The date the comment was submitted.
	 *
	 * [--comment_date_gmt=<yyyy-mm-dd-hh-ii-ss>]
	 * : The date the comment was submitted in the GMT timezone.
	 *
	 * [--comment_karma=<comment_karma>]
	 * : The karma of the comment. Default 0.
	 *
	 * [--comment_parent=<comment_parent>]
	 * : ID of this comment's parent, if any. Default 0.
	 *
	 * [--comment_post_ID=<comment_post_ID>]
	 * : ID of the post that relates to the comment, if any.
	 *
	 * [--comment_type=<comment_type>]
	 * : Comment type. Default 'comment'.
	 *
	 * [--comment_meta=<comment_meta>]
	 * : Array in JSON format of comment meta values keyed by their comment meta key.
	 *
	 * [--user_id=<user_id>]
	 * : ID of the user who submitted the comment. Default 0.
	 *
	 * [--<field>=<value>]
	 * : Associative args for the new comment. See wp_insert_comment().
	 *
	 * [--porcelain]
	 * : Output just the new comment id.
	 *
	 * ## EXAMPLES
	 *
	 *     # Create comment.
	 *     $ wp comment create --comment_post_ID=15 --comment_content="hello blog" --comment_author="wp-cli"
	 *     Success: Created comment 932.
	 *
	 *     # Create a note (WordPress 6.9+).
	 *     $ wp comment create --comment_post_ID=15 --comment_content="This block needs revision" --comment_author="editor" --comment_type="note"
	 *     Success: Created comment 933.
	 *
	 * @param string[] $args Positional arguments. Unused.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function create( $args, $assoc_args ) {
		$assoc_args = Utils\parse_shell_arrays( $assoc_args, [ 'comment_meta' ] );

		$assoc_args = wp_slash( $assoc_args );
		parent::_create(
			$args,
			$assoc_args,
			function ( $params ) {
				if ( isset( $params['comment_post_ID'] ) ) {
					$post_id = $params['comment_post_ID'];
					$post    = get_post( $post_id );
					if ( ! $post ) {
						return new WP_Error( 'no_post', "Can't find post {$post_id}." );
					}
				} else {
					// Make sure it's set for older WP versions else get undefined PHP notice.
					$params['comment_post_ID'] = 0;
				}

				// We use wp_insert_comment() instead of wp_new_comment() to stay at a low level and
				// avoid wp_die() formatted messages or notifications
				$comment_id = wp_insert_comment( $params );

				if ( ! $comment_id ) {
					return new WP_Error( 'db_error', 'Could not create comment.' );
				}

				return $comment_id;
			}
		);
	}

	/**
	 * Updates one or more comments.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more IDs of comments to update.
	 *
	 * [--comment_agent=<comment_agent>]
	 * : The HTTP user agent of the comment author.
	 *
	 * [--comment_approved=<comment_approved>]
	 * : Whether the comment has been approved.
	 *
	 * [--comment_author=<comment_author>]
	 * : The name of the author of the comment.
	 *
	 * [--comment_author_email=<comment_author_email>]
	 * : The email address of the comment author.
	 *
	 * [--comment_author_IP=<comment_author_IP>]
	 * : The IP address of the comment author.
	 *
	 * [--comment_author_url=<comment_author_url>]
	 * : The URL address of the comment author.
	 *
	 * [--comment_content=<comment_content>]
	 * : The content of the comment.
	 *
	 * [--comment_date=<yyyy-mm-dd-hh-ii-ss>]
	 * : The date the comment was submitted.
	 *
	 * [--comment_date_gmt=<yyyy-mm-dd-hh-ii-ss>]
	 * : The date the comment was submitted in the GMT timezone. Note that
	 * wp_update_comment() always recalculates this from 'comment_date'.
	 *
	 * [--comment_karma=<comment_karma>]
	 * : The karma of the comment.
	 *
	 * [--comment_parent=<comment_parent>]
	 * : ID of this comment's parent, if any.
	 *
	 * [--comment_post_ID=<comment_post_ID>]
	 * : ID of the post that relates to the comment, if any.
	 *
	 * [--comment_type=<comment_type>]
	 * : Comment type.
	 *
	 * [--comment_meta=<comment_meta>]
	 * : Array in JSON format of comment meta values keyed by their comment meta key.
	 *
	 * [--user_id=<user_id>]
	 * : ID of the user who submitted the comment.
	 *
	 * --<field>=<value>
	 * : One or more fields to update. See wp_update_comment().
	 *
	 * ## EXAMPLES
	 *
	 *     # Update comment.
	 *     $ wp comment update 123 --comment_author='That Guy'
	 *     Success: Updated comment 123.
	 *
	 * @param string[] $args Positional arguments. Comment IDs to update.
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 */
	public function update( $args, $assoc_args ) {
		$assoc_args = Utils\parse_shell_arrays( $assoc_args, [ 'comment_meta' ] );

		$assoc_args = wp_slash( $assoc_args );
		parent::_update(
			$args,
			$assoc_args,
			function ( $params ) {
				if ( ! wp_update_comment( $params ) ) {
					return new WP_Error( 'db_error', 'Could not update comment.' );
				}

				return true;
			}
		);
	}

	/**
	 * Generates some number of new dummy comments.
	 *
	 * Creates a specified number of new comments with dummy data.
	 *
	 * ## OPTIONS
	 *
	 * [--count=<number>]
	 * : How many comments to generate?
	 * ---
	 * default: 100
	 * ---
	 *
	 * [--post_id=<post-id>]
	 * : Assign comments to a specific post.
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: progress
	 * options:
	 *   - progress
	 *   - ids
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Generate comments for the given post.
	 *     $ wp comment generate --format=ids --count=3 --post_id=123
	 *     138 139 140
	 *
	 *     # Add meta to every generated comment.
	 *     $ wp comment generate --format=ids --count=3 | xargs -d ' ' -I % wp comment meta add % foo bar
	 *     Success: Added custom field.
	 *     Success: Added custom field.
	 *     Success: Added custom field.
	 */
	public function generate( $args, $assoc_args ) {

		$defaults   = [
			'count'   => 100,
			'post_id' => 0,
		];
		$assoc_args = array_merge( $defaults, $assoc_args );

		$format = Utils\get_flag_value( $assoc_args, 'format', 'progress' );

		$notify = false;
		if ( 'progress' === $format ) {
			$notify = Utils\make_progress_bar( 'Generating comments', $assoc_args['count'] );
		}

		$comment_count = wp_count_comments();
		$total         = (int) $comment_count->total_comments;
		$limit         = $total + $assoc_args['count'];

		for ( $index = $total; $index < $limit; $index++ ) {
			$comment_id = wp_insert_comment(
				[
					'comment_content' => "Comment {$index}",
					'comment_post_ID' => $assoc_args['post_id'],
				]
			);
			if ( 'progress' === $format ) {
				$notify->tick();
			} elseif ( 'ids' === $format ) {
				echo $comment_id;
				if ( $index < $limit - 1 ) {
					echo ' ';
				}
			}
		}

		if ( 'progress' === $format ) {
			$notify->finish();
		}
	}

	/**
	 * Gets the data of a single comment.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The comment to get.
	 *
	 * [--field=<field>]
	 * : Instead of returning the whole comment, returns the value of a single field.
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
	 *     # Get comment.
	 *     $ wp comment get 21 --field=content
	 *     Thanks for all the comments, everyone!
	 */
	public function get( $args, $assoc_args ) {
		$comment_id = (int) $args[0];
		$comment    = get_comment( $comment_id );
		if ( empty( $comment ) ) {
			WP_CLI::error( 'Invalid comment ID.' );
		}

		// @phpstan-ignore property.notFound
		if ( ! isset( $comment->url ) ) {
			// @phpstan-ignore property.notFound
			$comment->url = get_comment_link( $comment );
		}

		if ( empty( $assoc_args['fields'] ) ) {
			$comment_array        = get_object_vars( $comment );
			$assoc_args['fields'] = array_keys( $comment_array );
		}

		$formatter = $this->get_formatter( $assoc_args );
		$formatter->display_item( $comment );
	}

	/**
	 * Gets a list of comments.
	 *
	 * Display comments based on all arguments supported by
	 * [WP_Comment_Query()](https://developer.wordpress.org/reference/classes/WP_Comment_Query/__construct/).
	 *
	 * ## OPTIONS
	 *
	 * [--<field>=<value>]
	 * : One or more args to pass to WP_Comment_Query.
	 *
	 * [--field=<field>]
	 * : Prints the value of a single field for each comment.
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
	 *   - ids
	 *   - csv
	 *   - json
	 *   - count
	 *   - yaml
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each comment:
	 *
	 * * comment_ID
	 * * comment_post_ID
	 * * comment_date
	 * * comment_approved
	 * * comment_author
	 * * comment_author_email
	 *
	 * These fields are optionally available:
	 *
	 * * comment_author_url
	 * * comment_author_IP
	 * * comment_date_gmt
	 * * comment_content
	 * * comment_karma
	 * * comment_agent
	 * * comment_type
	 * * comment_parent
	 * * user_id
	 * * url
	 *
	 * ## EXAMPLES
	 *
	 *     # List comment IDs.
	 *     $ wp comment list --field=ID
	 *     22
	 *     23
	 *     24
	 *
	 *     # List comments of a post.
	 *     $ wp comment list --post_id=1 --fields=ID,comment_date,comment_author
	 *     +------------+---------------------+----------------+
	 *     | comment_ID | comment_date        | comment_author |
	 *     +------------+---------------------+----------------+
	 *     | 1          | 2015-06-20 09:00:10 | Mr WordPress   |
	 *     +------------+---------------------+----------------+
	 *
	 *     # List approved comments.
	 *     $ wp comment list --number=3 --status=approve --fields=ID,comment_date,comment_author
	 *     +------------+---------------------+----------------+
	 *     | comment_ID | comment_date        | comment_author |
	 *     +------------+---------------------+----------------+
	 *     | 1          | 2015-06-20 09:00:10 | Mr WordPress   |
	 *     | 30         | 2013-03-14 12:35:07 | John Doe       |
	 *     | 29         | 2013-03-14 11:56:08 | Jane Doe       |
	 *     +------------+---------------------+----------------+
	 *
	 *     # List unapproved comments.
	 *     $ wp comment list --number=3 --status=hold --fields=ID,comment_date,comment_author
	 *     +------------+---------------------+----------------+
	 *     | comment_ID | comment_date        | comment_author |
	 *     +------------+---------------------+----------------+
	 *     | 8          | 2023-11-10 13:13:06 | John Doe       |
	 *     | 7          | 2023-11-10 13:09:55 | Mr WordPress   |
	 *     | 9          | 2023-11-10 11:22:31 | Jane Doe       |
	 *     +------------+---------------------+----------------+
	 *
	 *     # List comments marked as spam.
	 *     $ wp comment list --status=spam --fields=ID,comment_date,comment_author
	 *     +------------+---------------------+----------------+
	 *     | comment_ID | comment_date        | comment_author |
	 *     +------------+---------------------+----------------+
	 *     | 2          | 2023-11-10 11:22:31 | Jane Doe       |
	 *     +------------+---------------------+----------------+
	 *
	 *     # List comments in trash.
	 *     $ wp comment list --status=trash --fields=ID,comment_date,comment_author
	 *     +------------+---------------------+----------------+
	 *     | comment_ID | comment_date        | comment_author |
	 *     +------------+---------------------+----------------+
	 *     | 3          | 2023-11-10 11:22:31 | John Doe       |
	 *     +------------+---------------------+----------------+
	 *
	 *     # List notes for a specific post (WordPress 6.9+).
	 *     $ wp comment list --type=note --post_id=15 --fields=ID,comment_date,comment_content
	 *     +------------+---------------------+----------------------------------+
	 *     | comment_ID | comment_date        | comment_content                  |
	 *     +------------+---------------------+----------------------------------+
	 *     | 10         | 2024-11-10 14:30:00 | This block needs revision        |
	 *     | 11         | 2024-11-10 15:45:00 | Updated per feedback             |
	 *     +------------+---------------------+----------------------------------+
	 *
	 * @subcommand list
	 */
	public function list_( $args, $assoc_args ) {
		$formatter = $this->get_formatter( $assoc_args );

		if ( 'ids' === $formatter->format ) {
			$assoc_args['fields'] = 'comment_ID';
		}

		$assoc_args = self::process_csv_arguments_to_arrays( $assoc_args );

		if ( 'count' === $formatter->format ) {
			$assoc_args['count'] = true;
		}

		$need_url = 'url' === $formatter->field || in_array( 'url', (array) $formatter->fields, true );

		// Threaded results are nested, so they can't be loaded in chunks.
		if ( ! in_array( $formatter->format, [ 'count', 'ids' ], true ) && empty( $assoc_args['hierarchical'] ) ) {
			$formatter->display_items( $this->query_comments_in_chunks( $assoc_args, $need_url ) );
			return;
		}

		$query    = new WP_Comment_Query();
		$comments = $query->query( $assoc_args );

		if ( 'count' === $formatter->format ) {
			/**
			 * @var int<0, max> $comments
			 */
			echo $comments;
			return;
		} else {
			/**
			 * @var array<int, \WP_Comment>|array<int<0, max>> $comments
			 */

			if ( 'ids' === $formatter->format ) {
				/**
				 * @var \WP_Comment[] $comments
				 */
				$items = wp_list_pluck( $comments, 'comment_ID' );

				$comments = $items;
			} elseif ( is_array( $comments ) && $need_url ) {
				$comments = array_map(
					function ( $comment ) {
						/**
						 * @var \WP_Comment $comment
						 */
						// @phpstan-ignore property.notFound
						$comment->url = get_comment_link( (int) $comment->comment_ID );
						return $comment;
					},
					$comments
				);
			}
			$formatter->display_items( $comments );
		}
	}

	/**
	 * Query comments in chunks, so that they don't all have to be held in memory at once.
	 *
	 * The IDs of all matching comments are queried first. The comments are then loaded
	 * a chunk at a time, and the object cache is cleared after each chunk. Formats that
	 * can be written item by item are then streamed by the formatter.
	 *
	 * Fields that WP_Comment reads from the comment's post are read from the object cache.
	 * The formatter reads the requested fields of each comment while it is the current
	 * item, before the cache of its chunk is cleared, even when it can't stream them.
	 *
	 * @param array<string, mixed> $query_args WP_Comment_Query arguments.
	 * @param bool                 $need_url   Whether to add the `url` property to each comment.
	 * @return \Generator<int, \WP_Comment>
	 */
	private function query_comments_in_chunks( $query_args, $need_url ) {
		$result = ( new WP_Comment_Query() )->query(
			array_merge(
				$query_args,
				[
					'fields' => 'ids',
					'count'  => false,
				]
			)
		);

		$ids = [];
		foreach ( is_array( $result ) ? $result : [] as $id ) {
			if ( is_numeric( $id ) ) {
				$ids[] = (int) $id;
			}
		}

		$chunk_args = $query_args;
		unset( $chunk_args['number'], $chunk_args['offset'], $chunk_args['paged'] );
		// The order is restored from $ids below. Ordering by `comment__in` in SQL would
		// need a FIELD() call with one argument per comment, which SQLite does not allow.
		$chunk_args['orderby']       = 'none';
		$chunk_args['fields']        = '';
		$chunk_args['count']         = false;
		$chunk_args['no_found_rows'] = true;
		// Load the posts of each chunk in one query, as fields like `post_title` read them.
		$chunk_args['update_comment_post_cache'] = true;

		// Slice one chunk at a time, as array_chunk() would hold a second copy of all IDs.
		$total = count( $ids );
		for ( $offset = 0; $offset < $total; $offset += self::LIST_CHUNK_SIZE ) {
			$chunk = array_slice( $ids, $offset, self::LIST_CHUNK_SIZE );

			$chunk_args['comment__in'] = $chunk;

			$comments = [];
			foreach ( (array) ( new WP_Comment_Query() )->query( $chunk_args ) as $comment ) {
				if ( $comment instanceof \WP_Comment ) {
					$comments[ (int) $comment->comment_ID ] = $comment;
				}
			}

			foreach ( $chunk as $comment_id ) {
				if ( ! isset( $comments[ (int) $comment_id ] ) ) {
					continue;
				}

				$comment = $comments[ (int) $comment_id ];
				if ( $need_url ) {
					// @phpstan-ignore property.notFound
					$comment->url = get_comment_link( $comment );
				}
				yield $comment;
			}

			unset( $comments );
			self::clear_runtime_object_cache();
		}
	}

	/**
	 * Deletes a comment.
	 *
	 * ## OPTIONS
	 *
	 * [<id>...]
	 * : One or more IDs of comments to delete.
	 *
	 * [--all]
	 * : If set, all comments will be deleted. Without `--force`, comments
	 * already in the trash are left alone (spam comments are still permanently
	 * deleted by WordPress). Block editor notes (comments of type `note`) are
	 * not included. This command might be slow on a site with lots of comments.
	 *
	 * [--force]
	 * : Skip the trash bin.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message when using `--all`.
	 *
	 * ## EXAMPLES
	 *
	 *     # Delete comment.
	 *     $ wp comment delete 1337 --force
	 *     Success: Deleted comment 1337.
	 *
	 *     # Delete multiple comments.
	 *     $ wp comment delete 1337 2341 --force
	 *     Success: Deleted comment 1337.
	 *     Success: Deleted comment 2341.
	 *
	 *     # Move all comments to trash (leaving already trashed comments alone).
	 *     $ wp comment delete --all --yes
	 *     Success: Trashed comment 1337.
	 *     Success: Trashed comment 2341.
	 *     Success: Trashed 2 comments.
	 *
	 *     # Permanently delete all comments, including spam and trashed comments.
	 *     $ wp comment delete --all --force --yes
	 *     Success: Deleted comment 1337.
	 *     Success: Deleted comment 2341.
	 *     Success: Deleted 2 comments.
	 */
	public function delete( $args, $assoc_args ) {
		$all   = (bool) Utils\get_flag_value( $assoc_args, 'all', false );
		$force = (bool) Utils\get_flag_value( $assoc_args, 'force', false );

		if ( $all && ! empty( $args ) ) {
			WP_CLI::error( 'Cannot specify both comment IDs and --all.' );
		}

		if ( $all ) {
			$args = $this->get_all_comment_ids( $force );

			if ( empty( $args ) ) {
				WP_CLI::success( 'No comments deleted.' );
				return;
			}

			$total  = count( $args );
			$action = ( $force || ! EMPTY_TRASH_DAYS ) ? 'permanently delete' : 'delete';
			WP_CLI::confirm(
				sprintf(
					'Are you sure you want to %s %d %s?',
					$action,
					$total,
					Utils\pluralize( 'comment', $total )
				),
				$assoc_args
			);
		} elseif ( empty( $args ) ) {
			WP_CLI::error( 'Please specify one or more comment IDs, or use --all.' );
		}

		$trashed = 0;
		$deleted = 0;
		$failed  = 0;

		parent::_delete(
			$args,
			$assoc_args,
			static function ( $comment_id ) use ( $force, &$trashed, &$deleted, &$failed ) {
				$comment_status = wp_get_comment_status( $comment_id );
				$result         = wp_delete_comment( $comment_id, $force );

				if ( ! $result ) {
					++$failed;
					return [ 'error', "Failed deleting comment {$comment_id}." ];
				}

				$is_deleted = $force || ! EMPTY_TRASH_DAYS || in_array( $comment_status, [ 'trash', 'spam' ], true );
				if ( $is_deleted ) {
					++$deleted;
					return [ 'success', "Deleted comment {$comment_id}." ];
				}

				++$trashed;
				return [ 'success', "Trashed comment {$comment_id}." ];
			},
			$all ? function () use ( &$trashed, &$deleted, &$failed ) {
				$this->report_delete_all_summary( $trashed, $deleted, $failed );
			} : null
		);
	}

	private function call( $args, $status, $success, $failure ) {
		$comment_id = absint( $args );

		/**
		 * @var callable $func
		 */
		$func = "wp_{$status}_comment";

		if ( ! $func( $comment_id ) ) {
			WP_CLI::error( sprintf( $failure, "comment {$comment_id}" ) );
		}
		WP_CLI::success( sprintf( $success, "comment {$comment_id}" ) );
	}

	private function set_status( $args, $status, $success ) {
		$comment = $this->fetcher->get_check( $args );

		$result = wp_set_comment_status( $comment->comment_ID, $status, true );

		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result );
		}

		WP_CLI::success( "{$success} comment {$comment->comment_ID}." );
	}

	/**
	 * Warns if `$_SERVER['SERVER_NAME']` not set as used in email from-address sent to post author in `wp_notify_postauthor()`.
	 */
	private function check_server_name() {
		if ( empty( $_SERVER['SERVER_NAME'] ) ) {
			WP_CLI::warning( 'Site url not set - defaulting to \'example.com\'. Any notification emails sent to post author may appear to come from \'example.com\'.' );
			$_SERVER['SERVER_NAME'] = 'example.com';
		}
	}

	/**
	 * Trashes a comment.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : The IDs of the comments to trash.
	 *
	 * ## EXAMPLES
	 *
	 *     # Trash comment.
	 *     $ wp comment trash 1337
	 *     Success: Trashed comment 1337.
	 */
	public function trash( $args, $assoc_args ) {
		foreach ( $args as $id ) {
			$this->call( $id, __FUNCTION__, 'Trashed %s.', 'Failed trashing %s.' );
		}
	}

	/**
	 * Untrashes a comment.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : The IDs of the comments to untrash.
	 *
	 * ## EXAMPLES
	 *
	 *     # Untrash comment.
	 *     $ wp comment untrash 1337
	 *     Success: Untrashed comment 1337.
	 */
	public function untrash( $args, $assoc_args ) {
		$this->check_server_name();
		foreach ( $args as $id ) {
			$this->call( $id, __FUNCTION__, 'Untrashed %s.', 'Failed untrashing %s.' );
		}
	}

	/**
	 * Marks a comment as spam.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : The IDs of the comments to mark as spam.
	 *
	 * ## EXAMPLES
	 *
	 *     # Spam comment.
	 *     $ wp comment spam 1337
	 *     Success: Marked as spam comment 1337.
	 */
	public function spam( $args, $assoc_args ) {
		foreach ( $args as $id ) {
			$this->call( $id, __FUNCTION__, 'Marked %s as spam.', 'Failed marking %s as spam.' );
		}
	}

	/**
	 * Unmarks a comment as spam.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : The IDs of the comments to unmark as spam.
	 *
	 * ## EXAMPLES
	 *
	 *     # Unspam comment.
	 *     $ wp comment unspam 1337
	 *     Success: Unspammed comment 1337.
	 */
	public function unspam( $args, $assoc_args ) {
		$this->check_server_name();
		foreach ( $args as $id ) {
			$this->call( $id, __FUNCTION__, 'Unspammed %s.', 'Failed unspamming %s.' );
		}
	}

	/**
	 * Approves a comment.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : The IDs of the comments to approve.
	 *
	 * ## EXAMPLES
	 *
	 *     # Approve comment.
	 *     $ wp comment approve 1337
	 *     Success: Approved comment 1337.
	 */
	public function approve( $args, $assoc_args ) {
		$this->check_server_name();
		foreach ( $args as $id ) {
			$this->set_status( $id, 'approve', 'Approved' );
		}
	}

	/**
	 * Unapproves a comment.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : The IDs of the comments to unapprove.
	 *
	 * ## EXAMPLES
	 *
	 *     # Unapprove comment.
	 *     $ wp comment unapprove 1337
	 *     Success: Unapproved comment 1337.
	 */
	public function unapprove( $args, $assoc_args ) {
		$this->check_server_name();
		foreach ( $args as $id ) {
			$this->set_status( $id, 'hold', 'Unapproved' );
		}
	}

	/**
	 * Counts comments, on whole blog or on a given post.
	 *
	 * ## OPTIONS
	 *
	 * [<post-id>]
	 * : The ID of the post to count comments in.
	 *
	 * ## EXAMPLES
	 *
	 *     # Count comments on whole blog.
	 *     $ wp comment count
	 *     approved:        33
	 *     spam:            3
	 *     trash:           1
	 *     post-trashed:    0
	 *     all:             34
	 *     moderated:       1
	 *     total_comments:  37
	 *
	 *     # Count comments in a post.
	 *     $ wp comment count 42
	 *     approved:        19
	 *     spam:            0
	 *     trash:           0
	 *     post-trashed:    0
	 *     all:             19
	 *     moderated:       0
	 *     total_comments:  19
	 */
	public function count( $args, $assoc_args ) {
		$post_id = $args[0] ?? 0;

		$count = wp_count_comments( $post_id );

		// Move total_comments to the end of the object
		$total = $count->total_comments;
		unset( $count->total_comments );
		// @phpstan-ignore assign.propertyReadOnly
		$count->total_comments = $total;

		foreach ( (array) $count as $status => $status_count ) {
			WP_CLI::line( str_pad( "$status:", 17 ) . $status_count );
		}
	}

	/**
	 * Recalculates the comment_count value for one or more posts.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : IDs for one or more posts to update.
	 *
	 * ## EXAMPLES
	 *
	 *     # Recount comment for the post.
	 *     $ wp comment recount 123
	 *     Updated post 123 comment count to 67.
	 */
	public function recount( $args ) {
		foreach ( $args as $id ) {
			if ( wp_update_comment_count( $id ) ) {
				/**
				 * @var \WP_Post $post
				 */
				$post = get_post( $id );
				WP_CLI::log( "Updated post {$post->ID} comment count to {$post->comment_count}." );
			} else {
				WP_CLI::warning( "Post {$id} doesn't exist." );
			}
		}
	}

	/**
	 * Gets the status of a comment.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The ID of the comment to check.
	 *
	 * ## EXAMPLES
	 *
	 *     # Get status of comment.
	 *     $ wp comment status 1337
	 *     approved
	 */
	public function status( $args, $assoc_args ) {
		list( $comment_id ) = $args;

		$status = wp_get_comment_status( $comment_id );

		if ( false === $status ) {
			WP_CLI::error( "Could not check status of comment {$comment_id}." );
		} else {
			WP_CLI::line( $status );
		}
	}

	/**
	 * Verifies whether a comment exists.
	 *
	 * Displays a success message if the comment does exist.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : The ID of the comment to check.
	 *
	 * ## EXAMPLES
	 *
	 *     # Check whether comment exists.
	 *     $ wp comment exists 1337
	 *     Success: Comment with ID 1337 exists.
	 */
	public function exists( $args ) {
		if ( $this->fetcher->get( $args[0] ) ) {
			WP_CLI::success( "Comment with ID {$args[0]} exists." );
		}
	}

	/**
	 * Reports the summary for `wp comment delete --all`.
	 *
	 * @param int $trashed Number of comments moved to the trash.
	 * @param int $deleted Number of comments permanently deleted.
	 * @param int $failed  Number of comments that failed to delete.
	 * @return void
	 */
	private function report_delete_all_summary( int $trashed, int $deleted, int $failed ): void {
		$parts = [];
		if ( $trashed > 0 ) {
			$parts[] = sprintf( 'trashed %d %s', $trashed, Utils\pluralize( 'comment', $trashed ) );
		}
		if ( $deleted > 0 ) {
			$parts[] = sprintf( 'deleted %d %s', $deleted, Utils\pluralize( 'comment', $deleted ) );
		}

		if ( $failed > 0 ) {
			$parts[] = sprintf( 'failed deleting %d %s', $failed, Utils\pluralize( 'comment', $failed ) );
			WP_CLI::error( ucfirst( implode( ', ', $parts ) ) . '.', false );
		} elseif ( ! empty( $parts ) ) {
			WP_CLI::success( ucfirst( implode( ' and ', $parts ) ) . '.' );
		}
	}

	/**
	 * Gets all available comment IDs.
	 *
	 * @param bool $include_trashed Whether to include comments in the trash.
	 * @return list<int<0, max>>
	 */
	private function get_all_comment_ids( $include_trashed = false ): array {
		$query = new WP_Comment_Query();

		/** @var list<int<0, max>> $comments */
		$comments = $query->query(
			[
				'fields' => 'ids',
				'number' => 0, // Get all comments.
				'status' => $include_trashed ? 'any' : [ 'all', 'spam' ],
			]
		);

		return $comments;
	}
}
