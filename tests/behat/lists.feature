@mod @mod_quiz @quizaccess @quizaccess_roomcode
Feature: Check people and read the list
  In order to know afterwards who was in which room
  As a teacher
  I need a tick beside each name and a list with times

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | idnumber |
      | lecturer | Lena      | Keller   |          |
      | student  | Marco     | O'Neill  | 27-001   |
      | second   | Aylin     | Frei     | 27-002   |
    And the following "courses" exist:
      | fullname        | shortname |
      | Mechanics A & B | MECH      |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | lecturer | MECH   | teacher |
      | student  | MECH   | student |
      | second   | MECH   | student |
    And the following config values are set as admin:
      | showuseridentity | idnumber |
    And the following "activities" exist:
      | activity | name                     | course | idnumber | roomcode_enabled | roomcode_identity |
      | quiz     | Midterm: beams & trusses | MECH   | midterm  | 1                | 1                 |
    And the doors of the quiz "Midterm: beams & trusses" are open
    And the student "student" has scanned the code of the quiz "Midterm: beams & trusses"
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as lecturer

  @javascript @accessibility
  Scenario: Tick somebody and find it in the list
    When I follow "Who is in"
    And I press "Not checked 1"
    And I should see "Marco O'Neill"
    And I should see "27-001"
    And the page should meet accessibility standards
    And I press "Checked: Marco O'Neill"
    Then I should see "Everybody who is in was checked."
    And I follow "List"
    And the following should exist in the "reportbuilder-table" table:
      | First name    | ID number | How     |
      | Marco O'Neill | 27-001    | Scanned |
    And I should not see "Aylin Frei"
