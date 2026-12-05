@report @report_wikidownload @mod_wiki @accessibility
Feature: Download a whole wiki
  In order to keep, print or moderate wiki work outside Moodle
  As a teacher
  I need to download every page of a wiki in one zip

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Amira     | Benali   |
      | student2 | Tom       | Hart     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name        | firstpagetitle | wikimode      |
      | wiki     | C1     | Field guide | Home           | collaborative |
      | wiki     | C1     | Journals    | My journal     | individual    |
      | wiki     | C1     | Empty wiki  | Start          | collaborative |
    And I am on the "Field guide" "wiki activity" page logged in as teacher1
    And I press "Create page"
    And I set the following fields to these values:
      | HTML format | Owls hunt at night. |
    And I press "Save"
    And I log out
    And I am on the "Journals" "wiki activity" page logged in as student1
    And I press "Create page"
    And I set the following fields to these values:
      | HTML format | Week one notes by Amira. |
    And I press "Save"
    And I log out
    And I am on the "Journals" "wiki activity" page logged in as student2
    And I press "Create page"
    And I set the following fields to these values:
      | HTML format | Week one notes by Tom. |
    And I press "Save"
    And I log out

  @javascript
  Scenario: Teacher downloads a collaborative wiki
    Given I am on the "Field guide" "wiki activity" page logged in as teacher1
    When I navigate to "Download wiki" in current page administration
    Then I should see "Pages: 1. Files: 0."
    And I should not see "Wikis:"
    And following "Download zip" should download between "500" and "20000" bytes
    And the page should meet accessibility standards

  Scenario: Teacher downloads every journal, with or without names
    Given I am on the "Journals" "wiki activity" page logged in as teacher1
    When I navigate to "Download wiki" in current page administration
    Then I should see "Wikis: 2. Pages: 2."
    And following "Download zip" should download between "500" and "20000" bytes
    And following "Download without student names" should download between "500" and "20000" bytes

  Scenario: A student gets only their own journal
    Given the following "permission overrides" exist:
      | capability                 | permission | role    | contextlevel | reference |
      | report/wikidownload:view   | Allow      | student | Course       | C1        |
    And I am on the "Journals" "wiki activity" page logged in as student1
    When I navigate to "Download wiki" in current page administration
    Then I should see "Pages: 1."
    And I should not see "Wikis:"
    And "Download without student names" "link" should not exist

  Scenario: An empty wiki says so instead of offering a zip
    Given I am on the "Empty wiki" "wiki activity" page logged in as teacher1
    When I navigate to "Download wiki" in current page administration
    Then I should see "This wiki has no pages you can download yet."
    And "Download zip" "link" should not exist

  Scenario: Students cannot download a wiki by default
    When I am on the "Field guide" "wiki activity" page logged in as student1
    Then "Download wiki" "link" should not exist in current page administration
