@format @format_designer @javascript
Feature: The drawers stay clear of the full width content of Designer
  In order to use all of the course content
  As a teacher
  I need the course index, the block drawer and their toggle buttons beside the content, not on it

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format   | numsections |
      | Course 1 | C1        | designer | 1           |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name      | intro            | course | idnumber | section |
      | page     | Test page | Page description | C1     | page1    | 1       |
    And I change window size to "1366x768"

  Scenario: The drawer toggles stay beside the course page while both drawers are closed
    Given the following "user preferences" exist:
      | user     | preference         | value |
      | teacher1 | drawer-open-index  | 0     |
    And I log in as "teacher1"
    When I am on "Course 1" course homepage with editing mode on
    And I click on "Close block drawer" "button"
    Then "#page.drawers.show-drawer-left" "css_element" should not exist
    And "#page.drawers.show-drawer-right" "css_element" should not exist
    And the "#region-main" css element should be clear of the drawers
    And the ".secondary-navigation" css element should be clear of the drawers

  Scenario: The open drawers stay beside the course page
    Given the following "user preferences" exist:
      | user     | preference         | value |
      | teacher1 | drawer-open-index  | 1     |
      | teacher1 | drawer-open-block  | 1     |
    # Below 1400px, Boost keeps only one drawer open.
    And I change window size to "1600x900"
    And I log in as "teacher1"
    When I am on "Course 1" course homepage with editing mode on
    Then "#page.drawers.show-drawer-left.show-drawer-right" "css_element" should exist
    And the "#region-main" css element should be clear of the drawers
    And the ".secondary-navigation" css element should be clear of the drawers

  Scenario: The course index stays beside an activity page
    Given the following "user preferences" exist:
      | user     | preference         | value |
      | teacher1 | drawer-open-index  | 1     |
    And I am on the "Test page" "page activity" page logged in as teacher1
    Then "#page.drawers.show-drawer-left" "css_element" should exist
    And the "#region-main" css element should be clear of the drawers
    And the ".secondary-navigation" css element should be clear of the drawers
