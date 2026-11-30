@format @format_designer @javascript @_file_upload
Feature: The background image of a section is kept in the files of the section
  In order to design my course
  As a teacher
  I need the background image of a section to change only when I save the section

  Background:
    Given Designer Pro is installed
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format   | numsections | enablecompletion |
      | Course 1 | C1        | designer | 2           | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on

  Scenario: The background image of a section shows after saving, in the form and until it is removed
    Given I edit the section "1"
    And I expand all fieldsets
    And I upload "lib/tests/fixtures/gd-logo.png" file to "Background image" filemanager
    And I press "Save changes"
    Then "//li[@id='section-1']//*[contains(@style, 'gd-logo.png')]" "xpath_element" should exist
    And "//li[@id='section-2']//*[contains(@style, 'gd-logo.png')]" "xpath_element" should not exist
    # Opening the form and cancelling it changes nothing.
    And I edit the section "1"
    And I expand all fieldsets
    And I should see "gd-logo.png" in the "Background image" "form_row"
    And I press "Cancel"
    And "//li[@id='section-1']//*[contains(@style, 'gd-logo.png')]" "xpath_element" should exist
    # Removing the image removes the background.
    And I edit the section "1"
    And I expand all fieldsets
    And I delete "gd-logo.png" from "Background image" filemanager
    And I press "Save changes"
    And "//li[@id='section-1']//*[contains(@style, 'gd-logo.png')]" "xpath_element" should not exist

  Scenario: A section that only has a completion background shows it once completed
    Given the following "activities" exist:
      | activity | name      | course | section | completion |
      | page     | Test page | C1     | 1       | 1          |
    And I edit the section "1"
    And I expand all fieldsets
    And I set the field "Use different background for completion" to "1"
    And I upload "lib/tests/fixtures/gd-logo.png" file to "Background image (completed)" filemanager
    And I press "Save changes"
    And I log out
    When I am on the "Course 1" course page logged in as student1
    Then "//li[@id='section-1']//*[contains(@style, 'gd-logo.png')]" "xpath_element" should not exist
    And I press "Mark as done"
    And I wait until the page is ready
    And I reload the page
    And "//li[@id='section-1']//*[contains(@style, 'gd-logo.png')]" "xpath_element" should exist
