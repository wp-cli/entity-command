Feature: Set 'autoload' value for an option

  Scenario: Option doesn't exist
    Given a WP install

    When I try `wp option set-autoload foo yes`
    Then STDERR should be:
      """
      Error: Could not get 'foo' option. Does it exist?
      """

  Scenario: Invalid 'autoload' value provided
    Given a WP install

    When I run `wp option add foo bar`
    Then STDOUT should contain:
      """
      Success:
      """

    When I try `wp option set-autoload foo invalid`
    Then STDERR should be:
      """
      Error: Invalid value specified for positional arg.
      """

  @less-than-wp-6.6
  Scenario: Successfully updates autoload value
    Given a WP install

    When I run `wp option add foo bar`
    Then STDOUT should contain:
      """
      Success:
      """

    When I run `wp option get-autoload foo`
    Then STDOUT should be:
      """
      yes
      """

    When I run `wp option set-autoload foo no`
    Then STDOUT should be:
      """
      Success: Updated autoload value for 'foo' option.
      """

    When I run the previous command again
    Then STDOUT should be:
      """
      Success: Autoload value passed for 'foo' option is unchanged.
      """

    When I run `wp option get-autoload foo`
    Then STDOUT should be:
      """
      no
      """

  @require-wp-6.6
  Scenario: Successfully updates autoload value
    Given a WP install

    When I run `wp option add foo bar`
    Then STDOUT should contain:
      """
      Success:
      """

    When I run `wp option get-autoload foo`
    Then STDOUT should be:
      """
      on
      """

    When I run `wp option set-autoload foo off`
    Then STDOUT should be:
      """
      Success: Updated autoload value for 'foo' option.
      """

    When I run the previous command again
    Then STDOUT should be:
      """
      Success: Autoload value passed for 'foo' option is unchanged.
      """

    When I run `wp option get-autoload foo`
    Then STDOUT should be:
      """
      off
      """

  Scenario: Switching autoload off removes the option from the cached alloptions
    Given a WP install

    When I run `wp option add autoload_cache_test foo --autoload=yes`
    Then STDOUT should contain:
      """
      Success:
      """

    # Prime the alloptions cache and run set-autoload in the same process
    # ('launch' => false; runcommand() launches a child process by default),
    # simulating a persistent object cache where the stale entry would
    # otherwise survive across requests.
    When I run `wp eval 'wp_load_alloptions(); WP_CLI::runcommand( "option set-autoload autoload_cache_test no", array( "launch" => false ) ); $alloptions = wp_cache_get( "alloptions", "options" ); echo array_key_exists( "autoload_cache_test", $alloptions ) ? "still-cached" : "removed-from-cache";'`
    Then STDOUT should contain:
      """
      removed-from-cache
      """

    When I run `wp option get autoload_cache_test`
    Then STDOUT should be:
      """
      foo
      """

    # Switching autoload back on must add the option to the cached
    # alloptions again in the same process.
    When I run `wp eval 'wp_load_alloptions(); WP_CLI::runcommand( "option set-autoload autoload_cache_test yes", array( "launch" => false ) ); $alloptions = wp_cache_get( "alloptions", "options" ); echo array_key_exists( "autoload_cache_test", $alloptions ) ? "back-in-cache" : "not-cached";'`
    Then STDOUT should contain:
      """
      back-in-cache
      """
