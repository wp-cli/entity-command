Feature: Manage WordPress comments

  Background:
    Given a WP install

  Scenario: Creating/updating/deleting comments
    When I run `wp comment create --comment_post_ID=1 --comment_content='Hello' --comment_author='Billy' --porcelain`
    Then STDOUT should be a number
    And save STDOUT as {COMMENT_ID}

    When I run `wp comment exists {COMMENT_ID}`
    Then STDOUT should be:
      """
	  Success: Comment with ID {COMMENT_ID} exists.
      """

    When I run `wp comment update {COMMENT_ID} --comment_author='Johnny'`
    Then STDOUT should not be empty

    When I run `wp comment get {COMMENT_ID} --field=author`
    Then STDOUT should be:
      """
      Johnny
      """

    When I run `wp comment delete {COMMENT_ID}`
    Then STDOUT should be:
      """
	  Success: Trashed comment {COMMENT_ID}.
      """

    When I run `wp comment get {COMMENT_ID} --field=comment_approved`
    Then STDOUT should be:
      """
      trash
      """

    When I run `wp comment delete {COMMENT_ID} --force`
    Then STDOUT should be:
      """
      Success: Deleted comment {COMMENT_ID}.
      """

    When I try `wp comment get {COMMENT_ID}`
    Then STDERR should be:
      """
      Error: Invalid comment ID.
      """
    And the return code should be 1

    Given these setup commands:
      | command                               |
      | wp comment create --comment_post_ID=1 |
      | wp comment create --comment_post_ID=1 |
    When I run `wp comment delete 3 4`
    Then STDOUT should be:
      """
      Success: Trashed comment 3.
      Success: Trashed comment 4.
      """

    When I run `wp comment delete 3`
    Then STDOUT should be:
      """
      Success: Deleted comment 3.
      """

    When I try `wp comment get 3`
    Then STDERR should be:
      """
      Error: Invalid comment ID.
      """
    And the return code should be 1

  Scenario: Updating an invalid comment should return an error
    Given a WP install

    When I try `wp comment update 22 --comment_author=Foo`
    Then the return code should be 1
    And STDERR should contain:
      """
      Warning: Could not update comment.
      """

  Scenario: Get details about an existing comment
    When I run `wp comment get 1`
    Then STDOUT should be a table containing rows:
      | Field               | Value     |
      | comment_approved    | 1         |

    When I run `wp comment get 1 --fields=comment_approved --format=json`
    Then STDOUT should be JSON containing:
      """
      {"comment_approved":"1"}
      """

    When I run `wp comment list --fields=comment_approved`
    Then STDOUT should be a table containing rows:
      | comment_approved |
      | 1                |

    When I run `wp comment list --field=approved`
    Then STDOUT should be:
      """
      1
      """

    When I run `wp comment list --format=ids`
    Then STDOUT should be:
      """
      1
      """

    When I run `wp comment list --comment__in=1 --orderby=comment__in --field=url`
    Then STDOUT should contain:
      """
      #comment-1
      """

    When I run `wp comment get 1 --field=url`
    Then STDOUT should contain:
      """
      #comment-1
      """

  Scenario: List the URLs of comments
    When I run `wp comment create --comment_post_ID=1 --porcelain`
    Then save STDOUT as {COMMENT_ID}

    When I run `wp comment list --comment__in=1,{COMMENT_ID} --orderby=comment__in --field=url`
    Then STDOUT should be:
      """
      https://example.com/?p=1#comment-1
      https://example.com/?p=1#comment-{COMMENT_ID}
      """

    When I run `wp comment list --comment__in={COMMENT_ID},1 --orderby=comment__in --field=url`
    Then STDOUT should be:
      """
      https://example.com/?p=1#comment-{COMMENT_ID}
      https://example.com/?p=1#comment-1
      """

  Scenario: Count comments
    When I run `wp comment count 1`
    Then STDOUT should contain:
      """
      approved:        1
      """
    And STDOUT should contain:
      """
      moderated:       0
      """
    And STDOUT should contain:
      """
      total_comments:  1
      """

    When I run `wp comment count`
    Then STDOUT should contain:
      """
      approved:        1
      """
    And STDOUT should contain:
      """
      moderated:       0
      """
    And STDOUT should contain:
      """
      total_comments:  1
      """

  @require-mysql
  Scenario: Approving/unapproving comments
    Given I run `wp comment create --comment_post_ID=1 --comment_approved=0 --porcelain`
    And save STDOUT as {COMMENT_ID}

    # With site url set.
    When I run `wp comment approve {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Approved comment {COMMENT_ID}.
      """

    When I try the previous command again
    Then STDERR should contain:
      """
      Error: Could not update comment status
      """
    And STDOUT should be empty
    And the return code should be 1

    When I run `wp comment get --field=comment_approved {COMMENT_ID}`
    Then STDOUT should be:
      """
      1
      """

    When I run `wp comment unapprove {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Unapproved comment {COMMENT_ID}.
      """

    When I run `wp comment get --field=comment_approved {COMMENT_ID}`
    Then STDOUT should be:
      """
      0
      """

    # Without site url set.
    When I try `wp comment approve {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Approved comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

    When I try `wp comment unapprove {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Unapproved comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

  # Approving an approved comment works in SQLite
  @require-sqlite
  Scenario: Approving/unapproving comments
    Given I run `wp comment create --comment_post_ID=1 --comment_approved=0 --porcelain`
    And save STDOUT as {COMMENT_ID}

    # With site url set.
    When I run `wp comment approve {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Approved comment {COMMENT_ID}.
      """

    When I try the previous command again
    Then STDOUT should be:
      """
      Success: Approved comment {COMMENT_ID}.
      """

    When I run `wp comment get --field=comment_approved {COMMENT_ID}`
    Then STDOUT should be:
      """
      1
      """

    When I run `wp comment unapprove {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Unapproved comment {COMMENT_ID}.
      """

    When I run `wp comment get --field=comment_approved {COMMENT_ID}`
    Then STDOUT should be:
      """
      0
      """

    # Without site url set.
    When I try `wp comment approve {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Approved comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

    When I try `wp comment unapprove {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Unapproved comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

  @skip-windows
  Scenario: Approving/unapproving comments with multidigit comment ID
    Given I run `wp comment delete $(wp comment list --field=ID)`
    And I run `wp comment generate --count=10 --quiet`
    And I run `wp comment create --comment_post_ID=1 --porcelain`
    And save STDOUT as {COMMENT_ID}

    # With site url set.
    When I run `wp comment unapprove {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Unapproved comment {COMMENT_ID}.
      """

    When I run `wp comment list --format=count --status=approve`
    Then STDOUT should be:
      """
      10
      """

    When I run `wp comment approve {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Approved comment {COMMENT_ID}.
      """

    When I run `wp comment list --format=count --status=approve`
    Then STDOUT should be:
      """
      11
      """

    # Without site url set.
    When I try `wp comment unapprove {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Unapproved comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

    When I try `wp comment approve {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Approved comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

  @skip-windows
  Scenario: Spam/unspam comments with multidigit comment ID
    Given I run `wp comment delete $(wp comment list --field=ID)`
    And I run `wp comment generate --count=10 --quiet`
    And I run `wp comment create --comment_post_ID=1 --porcelain`
    And save STDOUT as {COMMENT_ID}

    # With site url set.
    When I run `wp comment spam {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Marked comment {COMMENT_ID} as spam.
      """

    When I run `wp comment list --format=count --status=spam`
    Then STDOUT should be:
      """
      1
      """

    When I run `wp comment unspam {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Unspammed comment {COMMENT_ID}.
      """

    When I run `wp comment list --format=count --status=spam`
    Then STDOUT should be:
      """
      0
      """

    # Without site url set.
    When I run `wp comment spam {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Marked comment {COMMENT_ID} as spam.
      """

    When I try `wp comment unspam {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Unspammed comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

  @skip-windows
  Scenario: Trash/untrash comments with multidigit comment ID
    Given I run `wp comment delete $(wp comment list --field=ID) --force`
    And I run `wp comment generate --count=10 --quiet`
    And I run `wp comment create --comment_post_ID=1 --porcelain`
    And save STDOUT as {COMMENT_ID}

    # With site url set.
    When I run `wp comment trash {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Trashed comment {COMMENT_ID}.
      """

    When I run `wp comment list --format=count --status=trash`
    Then STDOUT should be:
      """
      1
      """

    When I run `wp comment untrash {COMMENT_ID} --url=www.example.com`
    Then STDOUT should be:
      """
      Success: Untrashed comment {COMMENT_ID}.
      """

    When I run `wp comment list --format=count --status=trash`
    Then STDOUT should be:
      """
      0
      """

    # Without site url set.
    When I run `wp comment trash {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Trashed comment {COMMENT_ID}.
      """

    When I try `wp comment untrash {COMMENT_ID}`
    Then STDOUT should be:
      """
      Success: Untrashed comment {COMMENT_ID}.
      """
    And STDERR should be:
      """
      Warning: Site url not set - defaulting to 'example.com'. Any notification emails sent to post author may appear to come from 'example.com'.
      """
    And the return code should be 0

  Scenario: Make sure WordPress receives the slashed data it expects
    When I run `wp comment create --comment_content='My\Comment' --porcelain`
    Then save STDOUT as {COMMENT_ID}

    When I run `wp comment get {COMMENT_ID} --field=comment_content`
    Then STDOUT should be:
      """
      My\Comment
      """

    When I run `wp comment update {COMMENT_ID} --comment_content='My\New\Comment'`
    Then STDOUT should not be empty

    When I run `wp comment get {COMMENT_ID} --field=comment_content`
    Then STDOUT should be:
      """
      My\New\Comment
      """

  Scenario: Approving/unapproving/unspamming/untrashing (approved) comments with no comment post id should not produce PHP notices for WP >= 4.4
    Given I run `wp comment create --comment_approved=0 --porcelain`
    And save STDOUT as {COMMENT_ID}
    When I run `wp comment approve {COMMENT_ID} --url=www.example.com`
    And I run `wp comment unapprove {COMMENT_ID} --url=www.example.com`

    Given I run `wp comment approve {COMMENT_ID} --url=www.example.com`
    When I run `wp comment spam {COMMENT_ID} --url=www.example.com`
    And I run `wp comment unspam {COMMENT_ID} --url=www.example.com`
    And I run `wp comment trash {COMMENT_ID} --url=www.example.com`
    And I run `wp comment untrash {COMMENT_ID} --url=www.example.com`

  Scenario: Delete all comments with --all flag
    Given a WP install
    And a session_no file:
      """
      n
      """
    And a session_yes file:
      """
      y
      """
    And I run `wp comment create --comment_post_ID=1 --comment_content='Comment 1' --porcelain`
    And save STDOUT as {COMMENT_ID_1}
    And I run `wp comment create --comment_post_ID=1 --comment_content='Comment 2' --porcelain`
    And save STDOUT as {COMMENT_ID_2}
    And I run `wp comment create --comment_post_ID=1 --comment_content='Comment 3' --porcelain`
    And save STDOUT as {COMMENT_ID_3}

    When I run `wp comment list --format=count`
    Then STDOUT should be:
      """
      4
      """

    When I run `wp comment delete --all < session_no`
    Then STDOUT should contain:
      """
      Are you sure you want to delete 4 comments? [y/n]
      """

    When I run `wp comment list --format=count`
    Then STDOUT should be:
      """
      4
      """

    When I run `wp comment delete --all < session_yes`
    Then STDOUT should contain:
      """
      Success: Trashed comment 1.
      """
    And STDOUT should contain:
      """
      Success: Trashed comment {COMMENT_ID_1}.
      """
    And STDOUT should contain:
      """
      Success: Trashed comment {COMMENT_ID_2}.
      """
    And STDOUT should contain:
      """
      Success: Trashed comment {COMMENT_ID_3}.
      """
    And STDOUT should contain:
      """
      Success: Trashed 4 comments.
      """

    When I run `wp comment list --format=count`
    Then STDOUT should be:
      """
      0
      """

    When I run `wp comment list --status=trash --format=count`
    Then STDOUT should be:
      """
      4
      """

    # Running --all again without --force leaves trashed comments alone.
    When I run `wp comment delete --all --yes`
    Then STDOUT should be:
      """
      Success: No comments deleted.
      """

    When I run `wp comment list --status=trash --format=count`
    Then STDOUT should be:
      """
      4
      """

    When I run `wp comment delete --all --force < session_no`
    Then STDOUT should contain:
      """
      Are you sure you want to permanently delete 4 comments? [y/n]
      """

    When I run `wp comment list --status=trash --format=count`
    Then STDOUT should be:
      """
      4
      """

    When I run `wp comment delete --all --force --yes`
    Then STDOUT should contain:
      """
      Success: Deleted comment 1.
      """
    And STDOUT should contain:
      """
      Success: Deleted comment {COMMENT_ID_1}.
      """
    And STDOUT should contain:
      """
      Success: Deleted comment {COMMENT_ID_2}.
      """
    And STDOUT should contain:
      """
      Success: Deleted comment {COMMENT_ID_3}.
      """
    And STDOUT should contain:
      """
      Success: Deleted 4 comments.
      """

    When I run `wp comment list --status=trash --format=count`
    Then STDOUT should be:
      """
      0
      """

  Scenario: Delete all comments with --all flag handles spam, pending, and trashed comments
    Given a WP install
    And I run `wp comment create --comment_post_ID=1 --comment_content='Spam comment' --comment_approved=spam --porcelain`
    And save STDOUT as {SPAM_ID}
    And I run `wp comment create --comment_post_ID=1 --comment_content='Trashed comment' --comment_approved=trash --porcelain`
    And save STDOUT as {TRASH_ID}
    And I run `wp comment create --comment_post_ID=1 --comment_content='Pending comment' --comment_approved=0 --porcelain`
    And save STDOUT as {PENDING_ID}

    When I run `wp comment delete --all --yes`
    Then STDOUT should contain:
      """
      Success: Trashed comment 1.
      """
    And STDOUT should contain:
      """
      Success: Trashed comment {PENDING_ID}.
      """
    And STDOUT should contain:
      """
      Success: Deleted comment {SPAM_ID}.
      """
    And STDOUT should not contain:
      """
      comment {TRASH_ID}.
      """
    And STDOUT should contain:
      """
      Success: Trashed 2 comments and deleted 1 comment.
      """

    When I run `wp comment list --status=spam --format=count`
    Then STDOUT should be:
      """
      0
      """

    When I run `wp comment list --status=trash --format=count`
    Then STDOUT should be:
      """
      3
      """

    When I run `wp comment delete --all --force --yes`
    Then STDOUT should contain:
      """
      Success: Deleted comment {TRASH_ID}.
      """
    And STDOUT should contain:
      """
      Success: Deleted 3 comments.
      """

    When I run `wp comment list --status=trash --format=count`
    Then STDOUT should be:
      """
      0
      """

  Scenario: Delete all comments when no comments exist and invalid argument combinations
    Given a WP install

    When I try `wp comment delete`
    Then STDERR should be:
      """
      Error: Please specify one or more comment IDs, or use --all.
      """
    And the return code should be 1

    When I try `wp comment delete 1 --all`
    Then STDERR should be:
      """
      Error: Cannot specify both comment IDs and --all.
      """
    And the return code should be 1

    Given I run `wp comment delete $(wp comment list --field=ID) --force`
    When I run `wp comment delete --all`
    Then STDOUT should be:
      """
      Success: No comments deleted.
      """

  Scenario: Delete comments with mixed success and failure
    Given a WP install
    And I run `wp comment create --comment_post_ID=1 --comment_content='Comment 1' --porcelain`
    And save STDOUT as {COMMENT_ID_1}
    And I run `wp comment create --comment_post_ID=1 --comment_content='Comment 2' --porcelain`
    And save STDOUT as {COMMENT_ID_2}

    When I try `wp comment delete 99999 {COMMENT_ID_1} {COMMENT_ID_2}`
    Then STDOUT should be:
      """
      Success: Trashed comment {COMMENT_ID_1}.
      Success: Trashed comment {COMMENT_ID_2}.
      """
    And STDERR should be:
      """
      Warning: Failed deleting comment 99999.
      """
    And the return code should be 1

    Given I run `wp comment create --comment_post_ID=1 --comment_content='Comment 3' --porcelain`
    And save STDOUT as {COMMENT_ID_3}
    And a fail-second.php file:
      """php
      <?php
      WP_CLI::add_wp_hook(
          'trashed_comment',
          static function ( $comment_id ) {
              static $done = false;
              if ( $done ) {
                  return;
              }
              $done     = true;
              $other_id = ( 1 === (int) $comment_id ) ? (int) getenv( 'OTHER_COMMENT_ID' ) : 1;
              wp_delete_comment( $other_id, true );
          }
      );
      """

    When I try `OTHER_COMMENT_ID={COMMENT_ID_3} wp --require=fail-second.php comment delete --all --yes`
    Then STDERR should contain:
      """
      Warning: Failed deleting comment
      """
    And STDERR should contain:
      """
      Error: Trashed 1 comment, failed deleting 1 comment.
      """
    And the return code should be 1

  Scenario: List more comments than are loaded from the database at a time
    Given a WP install
    And I run `wp comment generate --count=1200 --post_id=1`
    And I run `wp comment list --orderby=comment_ID --order=asc --format=ids`
    And save STDOUT as {IDS}

    When I run `wp comment list --orderby=comment_ID --order=asc --field=comment_ID | tr '\n' ' ' | sed 's/ $//'`
    Then STDOUT should be:
      """
      {IDS}
      """

    When I run `wp comment list --fields=comment_ID,comment_post_ID --format=csv | wc -l`
    Then STDOUT should contain:
      """
      1202
      """

    When I run `wp comment list --orderby=comment_ID --order=asc --number=1 --fields=comment_ID,url --format=csv`
    Then STDOUT should match /^comment_ID,url\n(\d+),https?:\/\/example\.com\/\?p=1#comment-\1$/

  Scenario: Batch deleting comments updates post comment_count even if interrupted mid-batch
    Given a WP install
    And I run `wp post create --post_title="Comment Batch" --post_status=publish --porcelain`
    And save STDOUT as {POST_ID}
    And I run `wp comment create --comment_post_ID={POST_ID} --comment_content="First" --comment_approved=1 --porcelain`
    And save STDOUT as {C1}
    And I run `wp comment create --comment_post_ID={POST_ID} --comment_content="Second" --comment_approved=1 --porcelain`
    And save STDOUT as {C2}
    And I run `wp comment create --comment_post_ID={POST_ID} --comment_content="Third" --comment_approved=1 --porcelain`
    And save STDOUT as {C3}

    When I run `wp post get {POST_ID} --field=comment_count`
    Then STDOUT should be:
      """
      3
      """

    When I run `wp comment delete {C1} {C2} --force`
    And I run `wp post get {POST_ID} --field=comment_count`
    Then STDOUT should be:
      """
      1
      """

    Given I run `wp comment create --comment_post_ID={POST_ID} --comment_content="Fourth" --comment_approved=1 --porcelain`
    And save STDOUT as {C4}
    And a die-on-second.php file:
      """php
      <?php
      WP_CLI::add_wp_hook(
          'delete_comment',
          static function ( $comment_id ) {
              if ( (int) $comment_id === (int) getenv( 'DIE_COMMENT_ID' ) ) {
                  wp_die( 'Simulated mid-batch abort' );
              }
          }
      );
      """

    When I try `DIE_COMMENT_ID={C4} wp --require=die-on-second.php comment delete {C3} {C4} --force`
    Then the return code should be 1

    When I run `wp post get {POST_ID} --field=comment_count`
    Then STDOUT should be:
      """
      1
      """
