Feature: Import users from CSV

  Scenario: Importing users from a CSV file
    Given a WP install
    And a users.csv file:
      """
      user_login,user_email,display_name,role
      bobjones,bobjones@example.com,Bob Jones,contributor
      newuser1,newuser1@example.com,New User,author
      admin,admin@example.com,Existing User,administrator
      """

    When I try `wp user import-csv users-incorrect.csv --skip-update`
    Then STDERR should be:
      """
      Error: Missing file: users-incorrect.csv
      """
    And the return code should be 1

    When I run `wp user import-csv users.csv`
    Then STDOUT should not be empty
    And an email should not be sent

    When I run `wp user list --format=count`
    Then STDOUT should be:
      """
      3
      """

    When I run `wp user list --format=json`
    Then STDOUT should be JSON containing:
      """
      [{
        "user_login":"admin",
        "display_name":"Existing User",
        "user_email":"admin@example.com",
        "roles":"administrator"
      }]
      """

  Scenario: Import new users on multisite
    Given a WP multisite install
    And a user-invalid.csv file:
      """
      user_login,user_email,display_name,role
      bob-jones,bobjones@example.com,Bob Jones,contributor
      """
    And a user-valid.csv file:
      """
      user_login,user_email,display_name,role
      bobjones,bobjones@example.com,Bob Jones,contributor
      """

    When I try `wp user import-csv user-invalid.csv`
	# Message changed from "Only lowercase..." to "Usernames can contain only lowercase..." in `wpmu_validate_user_signup()` WP 4.4 https://core.trac.wordpress.org/ticket/33336
    Then STDERR should contain:
      """
      lowercase letters (a-z) and numbers
      """
    And the return code should be 0

    When I run `wp user import-csv user-valid.csv`
    Then STDOUT should not be empty
    And an email should not be sent

    When I run `wp user get bobjones --field=display_name`
    Then STDOUT should be:
      """
      Bob Jones
      """

  Scenario: Import new users but don't update existing
    Given a WP install
    And a users.csv file:
      """
      user_login,user_email,display_name,role
      bobjones,bobjones@example.com,Bob Jones,contributor
      newuser1,newuser1@example.com,New User,author
      admin,admin@example.com,Existing User,administrator
      """

    When I run `wp user create bobjones bobjones@example.com --display_name="Robert Jones" --role=administrator`
    Then STDOUT should not be empty

    When I run `wp user import-csv users.csv --skip-update --send-email`
    Then STDOUT should not be empty
    And an email should be sent

    When I run `wp user list --format=count`
    Then STDOUT should be:
      """
      3
      """

    When I run `wp user get bobjones --fields=user_login,display_name,user_email,roles --format=json`
    Then STDOUT should be JSON containing:
      """
      {
        "user_login":"bobjones",
        "display_name":"Robert Jones",
        "user_email":"bobjones@example.com",
        "roles":"administrator"
      }
      """

  Scenario: Updating an existing user only changes the fields in the CSV file
    Given a WP install
    And a users.csv file:
      """
      user_login,user_email,first_name
      bobjones,bobjones@example.com,Bob
      newuser1,newuser1@example.com,New
      """

    When I run `wp user create bobjones bobjones@example.com --display_name="Robert Jones" --role=administrator --user_pass=bobspass --user_registered="2020-01-02 03:04:05"`
    Then STDOUT should not be empty

    When I run `wp user import-csv users.csv`
    Then STDOUT should be:
      """
      Success: bobjones updated.
      Success: newuser1 created.
      """

    When I run `wp user meta get bobjones first_name`
    Then STDOUT should be:
      """
      Bob
      """

    When I run `wp user get bobjones --fields=display_name,user_registered,roles --format=json`
    Then STDOUT should be JSON containing:
      """
      {
        "display_name":"Robert Jones",
        "user_registered":"2020-01-02 03:04:05",
        "roles":"administrator"
      }
      """

    When I run `wp user check-password bobjones bobspass`
    Then the return code should be 0

    When I run `wp user get newuser1 --field=roles`
    Then STDOUT should be:
      """
      subscriber
      """

  Scenario: Updating an existing user on multisite without a role in the CSV file
    Given a WP multisite install
    And a users.csv file:
      """
      user_login,user_email,first_name
      bobjones,bobjones@example.com,Bob
      """
    And a duplicate.csv file:
      """
      user_login,user_email,first_name,roles
      janedoe,janedoe@example.com,Jane,"editor,author"
      janedoe,janedoe@example.com,Janet,
      """

    When I run `wp user create bobjones bobjones@example.com --role=editor --user_pass=bobspass`
    And I run `wp site create --slug=second`
    Then STDOUT should not be empty

    # Already a member of the site, so the role is left alone.
    When I run `wp user import-csv users.csv`
    Then STDOUT should be:
      """
      Success: bobjones updated.
      """

    When I run `wp user get bobjones --field=roles`
    Then STDOUT should be:
      """
      editor
      """

    # Not a member of the site yet, so the user is added with the default role.
    When I run `wp --url=example.com/second user import-csv users.csv`
    Then STDOUT should be:
      """
      bobjones added as subscriber.
      Success: bobjones updated.
      """

    When I run `wp --url=example.com/second user get bobjones --field=roles`
    Then STDOUT should be:
      """
      subscriber
      """

    When I run `wp user get bobjones --field=roles`
    Then STDOUT should be:
      """
      editor
      """

    When I run `wp user check-password bobjones bobspass`
    Then the return code should be 0

    # A user created earlier in the same CSV is already a member, so a later row keeps their roles.
    When I run `wp --url=example.com/second user import-csv duplicate.csv`
    Then STDOUT should be:
      """
      Success: janedoe created.
      Success: janedoe updated.
      """

    When I run `wp --url=example.com/second user get janedoe --field=roles`
    Then STDOUT should be:
      """
      editor, author
      """

    When I run `wp user meta get janedoe first_name`
    Then STDOUT should be:
      """
      Janet
      """

  @skip-windows
  Scenario: Import users from a CSV file generated by `wp user list`
    Given a WP install

    When I run `wp user delete 1 --yes`
    And these setup commands:
      | command                                                                                         |
      | wp user create bobjones bobjones@example.com --display_name="Bob Jones" --role=contributor      |
      | wp user create billjones billjones@example.com --display_name="Bill Jones" --role=administrator |
    And I run `wp user add-role billjones author`
    Then STDOUT should not be empty

    When I run `wp user list --field=user_login | wc -l | tr -d ' '`
    Then STDOUT should be:
      """
      2
      """

    When I run `wp user list --format=csv > users.csv`
    Then the users.csv file should exist

    When I run `wp user delete $(wp user list --format=ids) --yes`
    Then STDOUT should not be empty

    When I run `wp user list --field=user_login | wc -l | tr -d ' '`
    Then STDOUT should be:
      """
      0
      """

    When I run `wp user import-csv users.csv`
    Then STDOUT should not be empty

    When I run `wp user list --fields=display_name,roles`
    Then STDOUT should be a table containing rows:
      | display_name      | roles                |
      | Bob Jones         | contributor          |
      | Bill Jones        | administrator,author |

  Scenario: Importing users from STDIN
    Given a WP install
    And a users.csv file:
      """
      user_login,user_email,display_name,role
      bobjones,bobjones@example.com,Bob Jones,contributor
      newuser1,newuser1@example.com,New User,author
      admin,admin@example.com,Existing User,administrator
      """

    When I try `wp user import-csv -`
    Then STDERR should be:
      """
      Error: Unable to read content from STDIN.
      """
    And the return code should be 1

    When I run `cat users.csv | wp user import-csv -`
    Then STDOUT should be:
      """
      Success: bobjones created.
      Success: newuser1 created.
      Success: admin updated.
      """
    And an email should not be sent

    When I run `wp user list --format=count`
    Then STDOUT should be:
      """
      3
      """

    When I run `wp user list --format=json`
    Then STDOUT should be JSON containing:
      """
      [{
        "user_login":"admin",
        "display_name":"Existing User",
        "user_email":"admin@example.com",
        "roles":"administrator"
      }]
      """
