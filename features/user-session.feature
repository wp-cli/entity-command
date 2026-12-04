Feature: Manage user session

  Background:
    Given a WP install

  @require-wp-4.0
  Scenario: Destroy user sessions
    Given these setup commands:
      | command                           |
      | wp eval 'wp_set_current_user(1);' |
      | wp eval 'wp_set_auth_cookie(1);'  |
      | wp eval 'wp_set_current_user(1);' |
      | wp eval 'wp_set_auth_cookie(1);'  |
    When I run `wp user session list admin --format=count`
    Then STDOUT should be:
      """
      2
      """

    When I run `wp user session destroy admin`
    Then STDOUT should be:
      """
      Success: Destroyed session. 1 remaining.
      """

    When I run `wp user session list admin --format=count`
    Then STDOUT should be:
      """
      1
      """

    When I run `wp user session destroy admin --all`
    Then STDOUT should be:
      """
      Success: Destroyed all sessions.
      """

    When I run `wp user session list admin --format=count`
    Then STDOUT should be:
      """
      0
      """

  @require-wp-4.0
  Scenario: Destroy a user session when there are no sessions
    When I run `wp user session destroy admin`
    Then STDOUT should be:
      """
      Success: No sessions to destroy.
      """
    And STDERR should be empty
    And the return code should be 0

  @require-wp-4.0
  Scenario: Destroy a user session with a token of 0 that does not exist
    When I try `wp user session destroy admin 0`
    Then STDERR should be:
      """
      Error: Session not found.
      """
    And STDOUT should be empty
    And the return code should be 1

    Given these setup commands:
      | command                           |
      | wp eval 'wp_set_current_user(1);' |
      | wp eval 'wp_set_auth_cookie(1);'  |
    When I try `wp user session destroy admin 0`
    Then STDERR should be:
      """
      Error: Session not found.
      """
    And the return code should be 1

    When I run `wp user session list admin --format=count`
    Then STDOUT should be:
      """
      1
      """
