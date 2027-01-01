@mod @mod_quiz @quizaccess @quizaccess_roomcode
Feature: Start a quiz with the code on the wall
  In order to let only people in the room start
  As a teacher
  I need a code that is shown there

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | lecturer | Lena      | Keller   |
      | student  | Marco     | O'Neill  |
    And the following "courses" exist:
      | fullname        | shortname |
      | Mechanics A & B | MECH      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | lecturer | MECH   | editingteacher |
      | student  | MECH   | student        |
    And the following "activities" exist:
      | activity | name                      | course | idnumber | roomcode_enabled |
      | quiz     | Midterm: beams & trusses  | MECH   | midterm  | 1                |
    And the following "question categories" exist:
      | contextlevel | reference | name  |
      | Course       | MECH      | Beams |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext               |
      | Beams            | truefalse | Beam | The beam bends at the end. |
    And quiz "Midterm: beams & trusses" contains the following questions:
      | question | page |
      | Beam     | 1    |

  @javascript
  Scenario: Open the door and see the code
    Given I am on the "Midterm: beams & trusses" "quizaccess_roomcode > Wall" page logged in as lecturer
    And I should see "The door is not open yet"
    When I press "Open the door"
    Then I should see "New code in"
    And I should see "of 1 are in"
    And I press "Close the door"
    And I should see "The door is closed"
    And I should not see "New code in"

  @javascript
  Scenario: A door that opens again shows the code of that moment
    Given I am on the "Midterm: beams & trusses" "quizaccess_roomcode > Wall" page logged in as lecturer
    And I press "Open the door"
    And the wall should show the present code of the quiz "Midterm: beams & trusses"
    And I press "Close the door"
    And I should see "The door is closed"
    And the quiz "Midterm: beams & trusses" uses codes of "8" digits
    When I press "Open the door"
    Then the wall should show the present code of the quiz "Midterm: beams & trusses"

  Scenario: Open the door without JavaScript
    Given I am on the "Midterm: beams & trusses" "quizaccess_roomcode > Wall" page logged in as lecturer
    When I press "Open the door"
    Then "Close the door" "button" should exist
    And I press "Close the door"
    And I should see "The door is closed"

  Scenario: Start with the code
    Given the doors of the quiz "Midterm: beams & trusses" are open
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as student
    And I should see "To start, you need the code that is shown in the room."
    And I should not see "Wall"
    When I press "Attempt quiz"
    And I set the field "Code on the wall" to "12"
    And I press "Start attempt"
    Then I should see "This code does not count."
    And I type the code of the quiz "Midterm: beams & trusses"
    And I press "Start attempt"
    And I should see "The beam bends at the end."

  @javascript
  Scenario: Fill in the settings from a preset
    Given I am on the "Midterm: beams & trusses" "quiz activity editing" page logged in as lecturer
    And I expand all fieldsets
    When I press "Classroom"
    Then I should see "Settings of \"Classroom\" filled in."
    And the field "On the wall" matches value "Only the digits"
    And the field "New code" matches value "Every 60 seconds"
    And I set the field "Door closes after (minutes)" to "20"
    And I press "Save and display"
    And I follow "Wall"
    And I press "Open the door"
    And I should see "The door closes at"
    And I should see "Open the quiz and type the digits."
