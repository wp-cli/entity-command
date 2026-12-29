Feature: Manage WordPress menu items

  Background:
    Given a WP install

  Scenario: Add / update / remove items from a menu

    When I run `wp post create --post_title='Test post' --porcelain`
    Then STDOUT should be a number
    And save STDOUT as {POST_ID}

    When I run `wp post list --post__in={POST_ID} --post_type=any --orderby=post__in --field=url`
    Then save STDOUT as {POST_LINK}

    When I run `wp term create post_tag 'Test term' --slug=test --description='This is a test term' --porcelain`
    Then STDOUT should be a number
    And save STDOUT as {TERM_ID}

    When I run `wp term list post_tag --include={TERM_ID} --orderby=include --field=url`
    Then save STDOUT as {TERM_LINK}

    When I run `wp menu create "Sidebar Menu"`
    Then STDOUT should not be empty

    When I run `wp menu item add-post sidebar-menu {POST_ID} --title="Custom Test Post" --description="Georgia peaches" --porcelain`
    Then save STDOUT as {POST_ITEM_ID}

    When I run `wp menu item update {POST_ITEM_ID} --description="Washington Apples"`
    Then STDOUT should be:
      """
      Success: Menu item updated.
      """

    When I run `wp menu item add-term sidebar-menu post_tag {TERM_ID} --porcelain`
    Then save STDOUT as {TERM_ITEM_ID}

    When I run `wp menu item add-custom sidebar-menu Apple https://apple.com --parent-id={POST_ITEM_ID} --porcelain`
    Then save STDOUT as {CUSTOM_ITEM_ID}

    When I run `wp menu item update {CUSTOM_ITEM_ID} --title=WordPress --link='https://wordpress.org' --target=_blank --position=2`
    Then STDOUT should be:
      """
      Success: Menu item updated.
      """

    When I run `wp menu item update {TERM_ITEM_ID} --position=3`
    Then STDOUT should be:
      """
      Success: Menu item updated.
      """

    When I run `wp menu item list sidebar-menu --fields=type,title,description,position,link,menu_item_parent`
    Then STDOUT should be a table containing rows:
      | type      | title            | description       | position | link                  | menu_item_parent |
      | post_type | Custom Test Post | Washington Apples | 1        | {POST_LINK}           | 0                |
      | custom    | WordPress        |                   | 2        | https://wordpress.org | {POST_ITEM_ID}   |
      | taxonomy  | Test term        |                   | 3        | {TERM_LINK}           | 0                |

    When I run `wp menu item list sidebar-menu --format=ids`
    Then STDOUT should not be empty

    When I run `wp menu item delete {CUSTOM_ITEM_ID}`
    Then STDOUT should be:
      """
      Success: Deleted 1 of 1 menu items.
      """
    And I run `wp menu item list sidebar-menu --format=count`
    And STDOUT should be:
      """
      2
      """

    When I run `wp menu item delete {POST_ITEM_ID} {TERM_ITEM_ID}`
    Then STDOUT should be:
      """
      Success: Deleted 2 of 2 menu items.
      """
    And I run `wp menu item list sidebar-menu --format=count`
    And STDOUT should be:
      """
      0
      """

  Scenario: Preserve grandparent item as ancestor of child item when parent item is removed.

    When I run `wp menu create "Grandparent Test"`
    Then STDOUT should not be empty

    When I run `wp menu item add-custom grandparent-test Grandparent https://example.com/grandparent --porcelain`
    Then save STDOUT as {GRANDPARENT_ID}

    When I run `wp menu item add-custom grandparent-test  Parent   https://example.com/parent   --porcelain  --parent-id={GRANDPARENT_ID}`
    Then save STDOUT as {PARENT_ID}

    When I run `wp menu item add-custom grandparent-test  Child https://example.com/child   --porcelain  --parent-id={PARENT_ID}`
    Then save STDOUT as {CHILD_ID}

    When I run `wp menu item list grandparent-test --fields=title,db_id,menu_item_parent`
    Then STDOUT should be a table containing rows:
      | title       | db_id            | menu_item_parent |
      | Grandparent | {GRANDPARENT_ID} | 0                |
      | Parent      | {PARENT_ID}      | {GRANDPARENT_ID} |
      | Child       | {CHILD_ID}       | {PARENT_ID}      |

    When I run `wp menu item delete {PARENT_ID}`
    And I run `wp cache flush`
    And I run `wp menu item list grandparent-test --fields=title,db_id,menu_item_parent`
    Then STDOUT should be a table containing rows:
      | title       | db_id            | menu_item_parent |
      | Grandparent | {GRANDPARENT_ID} | 0                |
      | Child       | {CHILD_ID}       | {GRANDPARENT_ID} |

  Scenario: Error deleting one or more menu items
    When I run `wp menu create "Sidebar Menu"`
    Then STDOUT should not be empty

    When I try `wp menu item delete 99999999`
    Then STDERR should be:
      """
      Warning: Couldn't delete menu item 99999999.
      Error: No menu items deleted.
      """
    And the return code should be 1

    When I run `wp menu item add-custom sidebar-menu Apple https://apple.com --porcelain`
    Then save STDOUT as {CUSTOM_ITEM_ID}

    When I try `wp menu item delete {CUSTOM_ITEM_ID} 99999999`
    Then STDERR should be:
      """
      Warning: Couldn't delete menu item 99999999.
      Error: Only deleted 1 of 2 menu items.
      """
    And the return code should be 1

  Scenario: Menu order is recalculated on insertion
    When I run `wp menu create "Sidebar Menu"`
    Then STDOUT should not be empty

    When I run `wp menu item add-custom sidebar-menu First https://first.com --porcelain`
    Then save STDOUT as {ITEM_ID_1}

    When I run `wp menu item add-custom sidebar-menu Second https://second.com --porcelain`
    Then save STDOUT as {ITEM_ID_2}

    When I run `wp menu item add-custom sidebar-menu Third https://third.com --porcelain`
    Then save STDOUT as {ITEM_ID_3}

    When I run `wp menu item list sidebar-menu --fields=type,title,position,link`
    Then STDOUT should be a table containing rows:
      | type   | title  | position | link               |
      | custom | First  | 1        | https://first.com  |
      | custom | Second | 2        | https://second.com |
      | custom | Third  | 3        | https://third.com  |

    When I run `wp menu item add-custom sidebar-menu Fourth https://fourth.com --position=2 --porcelain`
    Then save STDOUT as {ITEM_ID_4}

    When I run `wp menu item list sidebar-menu --fields=type,title,position,link`
    Then STDOUT should be a table containing rows:
      | type   | title  | position | link               |
      | custom | First  | 1        | https://first.com  |
      | custom | Fourth | 2        | https://fourth.com |
      | custom | Second | 3        | https://second.com |
      | custom | Third  | 4        | https://third.com  |

  Scenario: Menu order is recalculated on deletion
    When I run `wp menu create "Sidebar Menu"`
    Then STDOUT should not be empty

    When I run `wp menu item add-custom sidebar-menu First https://first.com --porcelain`
    Then save STDOUT as {ITEM_ID_1}

    When I run `wp menu item add-custom sidebar-menu Second https://second.com --porcelain`
    Then save STDOUT as {ITEM_ID_2}

    When I run `wp menu item add-custom sidebar-menu Third https://third.com --porcelain`
    Then save STDOUT as {ITEM_ID_3}

    When I run `wp menu item list sidebar-menu --fields=type,title,position,link`
    Then STDOUT should be a table containing rows:
      | type   | title  | position | link               |
      | custom | First  | 1        | https://first.com  |
      | custom | Second | 2        | https://second.com |
      | custom | Third  | 3        | https://third.com  |

    When I run `wp menu item delete {ITEM_ID_2}`
    Then STDOUT should be:
      """
      Success: Deleted 1 of 1 menu items.
      """

    When I run `wp menu item list sidebar-menu --fields=type,title,position,link`
    Then STDOUT should be a table containing rows:
      | type   | title  | position | link               |
      | custom | First  | 1        | https://first.com  |
      | custom | Third  | 2        | https://third.com  |

  Scenario: Only items of the same menu are reordered when its term ID and term taxonomy ID differ
    Given an orphaned-term.php file:
      """
      <?php
      global $wpdb;
      $wpdb->insert(
          $wpdb->terms,
          [
              'name' => 'Orphaned',
              'slug' => 'orphaned',
          ]
      );
      """
    And I run `wp eval-file orphaned-term.php`
    And I run `wp menu create "Sidebar Menu"`

    # The term taxonomy ID of this category is the term ID of the menu.
    When I run `wp term create category Unrelated --porcelain`
    Then save STDOUT as {TERM_ID}

    When I run `wp post create --post_title=Unrelated --post_status=publish --post_category={TERM_ID} --menu_order=5 --porcelain`
    Then save STDOUT as {POST_ID}

    When I run `wp menu item add-custom sidebar-menu First https://first.com --position=1 --porcelain`
    Then save STDOUT as {ITEM_ID_1}

    When I run `wp menu item add-custom sidebar-menu Second https://second.com --position=2 --porcelain`
    Then save STDOUT as {ITEM_ID_2}

    When I run `wp menu item add-custom sidebar-menu Third https://third.com --position=1 --porcelain`
    Then save STDOUT as {ITEM_ID_3}

    When I run `wp post get {POST_ID} --field=menu_order`
    Then STDOUT should be:
      """
      5
      """

    When I run `wp post list --post_type=nav_menu_item --fields=ID,menu_order`
    Then STDOUT should be a table containing rows:
      | ID          | menu_order |
      | {ITEM_ID_3} | 1          |
      | {ITEM_ID_1} | 2          |
      | {ITEM_ID_2} | 3          |

    When I run `wp menu item delete {ITEM_ID_3}`
    And I run `wp post list --post_type=nav_menu_item --fields=ID,menu_order`
    Then STDOUT should be a table containing rows:
      | ID          | menu_order |
      | {ITEM_ID_1} | 1          |
      | {ITEM_ID_2} | 2          |

    When I run `wp post get {POST_ID} --field=menu_order`
    Then STDOUT should be:
      """
      5
      """

  Scenario: Menu order is recalculated on update
    When I run `wp menu create "Sidebar Menu"`
    Then STDOUT should not be empty

    When I run `wp menu item add-custom sidebar-menu Alpha https://alpha.com --porcelain`
    Then save STDOUT as {ITEM_ID_1}

    When I run `wp menu item add-custom sidebar-menu Beta https://beta.com --porcelain`
    Then save STDOUT as {ITEM_ID_2}

    When I run `wp menu item add-custom sidebar-menu Gamma https://gamma.com --porcelain`
    Then save STDOUT as {ITEM_ID_3}

    When I run `wp menu item list sidebar-menu --fields=type,title,position,link`
    Then STDOUT should be a table containing rows:
      | type   | title | position | link               |
      | custom | Alpha | 1        | https://alpha.com  |
      | custom | Beta  | 2        | https://beta.com   |
      | custom | Gamma | 3        | https://gamma.com  |

    When I run `wp menu item update {ITEM_ID_3} --position=1`
    Then STDOUT should be:
      """
      Success: Menu item updated.
      """

    When I run `wp menu item list sidebar-menu --fields=type,title,position,link`
    Then STDOUT should be a table containing rows:
      | type   | title | position | link               |
      | custom | Gamma | 1        | https://gamma.com  |
      | custom | Alpha | 2        | https://alpha.com  |
      | custom | Beta  | 3        | https://beta.com   |

    When I run `wp menu item update {ITEM_ID_1} --position=3`
    Then STDOUT should be:
      """
      Success: Menu item updated.
      """

    When I run `wp menu item list sidebar-menu --fields=type,title,position,link`
    Then STDOUT should be a table containing rows:
      | type   | title | position | link               |
      | custom | Gamma | 1        | https://gamma.com  |
      | custom | Beta  | 2        | https://beta.com   |
      | custom | Alpha | 3        | https://alpha.com  |

  Scenario: Get menu item details
    When I run `wp menu create "Sidebar Menu"`
    Then STDOUT should not be empty

    When I run `wp menu item add-custom sidebar-menu Apple https://apple.com --porcelain`
    Then save STDOUT as {ITEM_ID}

    When I run `wp menu item get {ITEM_ID}`
    Then STDOUT should be a table containing rows:
      | Field    | Value           |
      | db_id    | {ITEM_ID}       |
      | type     | custom          |
      | title    | Apple           |
      | link     | https://apple.com |
      | position | 1               |

    When I run `wp menu item get {ITEM_ID} --format=json`
    Then STDOUT should be JSON containing:
      """
      {
        "db_id": {ITEM_ID},
        "type": "custom",
        "title": "Apple",
        "link": "https://apple.com"
      }
      """

    When I run `wp menu item get {ITEM_ID} --field=title`
    Then STDOUT should be:
      """
      Apple
      """

    When I run `wp menu item get {ITEM_ID} --fields=db_id,title,type --format=csv`
    Then STDOUT should be CSV containing:
      | Field  | Value      |
      | db_id  | {ITEM_ID}  |
      | title  | Apple      |
      | type   | custom     |

    When I try `wp menu item get 99999999`
    Then STDERR should be:
      """
      Error: Invalid menu item.
      """
    And the return code should be 1

    When I run `wp post create --post_title='Test Post' --porcelain`
    Then save STDOUT as {POST_ID}

    When I try `wp menu item get {POST_ID}`
    Then STDERR should be:
      """
      Error: Invalid menu item.
      """
    And the return code should be 1

  Scenario: Add a post type archive as a menu item

    When I run `wp menu create "Archive Menu"`
    Then STDOUT should not be empty

    When I run `wp menu item add-post-type-archive archive-menu post --porcelain`
    Then STDOUT should be a number
    And save STDOUT as {ITEM_ID}

    When I run `wp menu item list archive-menu --fields=db_id,type,object`
    Then STDOUT should be a table containing rows:
      | db_id     | type               | object |
      | {ITEM_ID} | post_type_archive  | post   |

    When I run `wp menu item get {ITEM_ID} --field=link`
    Then STDOUT should not be empty

    When I try `wp menu item add-post-type-archive archive-menu invalidposttype`
    Then STDERR should be:
      """
      Error: Invalid post type.
      """
    And the return code should be 1

