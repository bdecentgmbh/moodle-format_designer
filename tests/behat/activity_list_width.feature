@format @format_designer
Feature: Activities of a section in the list layout
  In order to see the activities of a section as one list
  As a student
  I need all activities of the list to have the same width

  @javascript
  Scenario: The last activity of a section in the list layout is as wide as the others
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | First    | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | format   | numsections | enablecompletion |
      | Course 1 | C1        | designer | 1           | 1                |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | name     | course | section | completion |
      | assign   | Assign 1 | C1     | 1       | 1          |
      | assign   | Assign 2 | C1     | 1       | 1          |
      | choice   | Choice 1 | C1     | 1       | 1          |
    And I change window size to "1366x768"
    When I am on the "Course 1" course page logged in as student1
    Then the visible "#section-1 .section.link-layout li.activity" css elements should have the same width
