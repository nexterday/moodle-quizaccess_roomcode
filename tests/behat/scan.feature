@mod @mod_quiz @quizaccess @quizaccess_roomcode
Feature: Come in with the phone or with the help of staff
  In order to start without typing
  As a student
  I need to scan the code, or somebody who lets me in

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | idnumber |
      | lecturer | Lena      | Keller   |          |
      | student  | Marco     | O'Neill  | 27-001   |
    And the following "courses" exist:
      | fullname        | shortname |
      | Mechanics A & B | MECH      |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | lecturer | MECH   | teacher |
      | student  | MECH   | student |
    And the following "activities" exist:
      | activity | name                     | course | idnumber | roomcode_enabled |
      | quiz     | Midterm: beams & trusses | MECH   | midterm  | 1                |
    And the following "question categories" exist:
      | contextlevel | reference | name  |
      | Course       | MECH      | Beams |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext               |
      | Beams            | truefalse | Beam | The beam bends at the end. |
    And quiz "Midterm: beams & trusses" contains the following questions:
      | question | page |
      | Beam     | 1    |

  Scenario: Scan and take the quiz on the phone
    Given the doors of the quiz "Midterm: beams & trusses" are open
    When I scan the code of the quiz "Midterm: beams & trusses"
    And I set the field "Username" to "student"
    And I set the field "Password" to "student"
    And I press "Log in"
    Then I should see "You are Marco O'Neill."
    And I press "Take the quiz on this device"
    And I should see "The beam bends at the end."

  Scenario: Scan for another device
    Given the doors of the quiz "Midterm: beams & trusses" are open
    And I log in as "student"
    When I scan the code of the quiz "Midterm: beams & trusses"
    And I press "I take the quiz on another device"
    Then I should see "You are in."
    And I am on the "Midterm: beams & trusses" "quiz activity" page
    And I press "Attempt quiz"
    And I should see "The beam bends at the end."

  Scenario: Scan at a closed door
    Given I log in as "student"
    When I scan the code of the quiz "Midterm: beams & trusses"
    And I press "Take the quiz on this device"
    Then I should see "The door is closed at the moment"
    And I follow "Type the code instead"
    And I should see "Attempt quiz"

  @javascript
  Scenario: The computer waits for the phone
    Given the doors of the quiz "Midterm: beams & trusses" are open
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as student
    When I press "Attempt quiz"
    And I click on "Use my phone to scan" "button" in the "Start attempt" "dialogue"
    Then I should see "This page notices it by itself."
    And the student "student" has scanned the code of the quiz "Midterm: beams & trusses"
    And I wait until "You are in. You can start now." "text" exists
    And I should not see "Code on the wall"
    And I click on "Start attempt" "button" in the "Start attempt" "dialogue"
    And I should see "The beam bends at the end."

  @javascript
  Scenario: Staff let a student in by hand
    Given I am on the "Midterm: beams & trusses" "quiz activity" page logged in as lecturer
    When I follow "Let somebody in"
    And I set the field "Student" to "Marco O'Neill"
    And I set the field "Reason" to "Something else (please write a note)"
    And I press "Let in"
    And I should see "Please write a short reason."
    And I set the field "Note" to "The projector lamp is broken"
    And I press "Let in"
    Then I should see "Marco O'Neill is in and can start now."
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as student
    And I press "Attempt quiz"
    And I should see "The beam bends at the end."
