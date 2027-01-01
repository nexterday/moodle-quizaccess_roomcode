@mod @mod_quiz @quizaccess @quizaccess_roomcode
Feature: Look after several rooms
  In order to run an exam in several rooms
  As a teacher
  I need a room for each group, a list of people and a way in for everybody

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | lecturer | Lena      | Keller   |
      | student  | Marco     | O'Neill  |
      | second   | Aylin     | Frei     |
      | third    | Jonas     | Huber    |
    And the following "courses" exist:
      | fullname        | shortname |
      | Mechanics A & B | MECH      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | lecturer | MECH   | editingteacher |
      | student  | MECH   | student        |
      | second   | MECH   | student        |
      | third    | MECH   | student        |
    And the following "groups" exist:
      | name       | course | idnumber |
      | HG E 7 & 8 | MECH   | G1       |
      | HG F 30    | MECH   | G2       |
    And the following "group members" exist:
      | user    | group |
      | student | G1    |
      | second  | G2    |
      | third   | G2    |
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
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as lecturer

  Scenario: Make a room for each group
    When I follow "Rooms"
    And I press "Make a room for each group"
    Then I should see "New rooms: 2"
    And I should see "HG E 7 & 8"
    And I should not see "The only room"
    And I set the field "Name of the room" to "HG F 30"
    And I press "Save the new room"
    And I should see "There is a room with this name already."
    And I set the field "Name of the room" to "ML D 28"
    And I press "Save the new room"
    And I press "Delete: ML D 28"
    And I should see "The room was deleted."
    And I click on "Edit: HG F 30" "link"
    And I set the field "Name of the room" to "HG F 33"
    And I press "Save changes"
    And I should see "HG F 33"

  @javascript @accessibility
  Scenario: See who is missing and open a door
    Given I follow "Rooms"
    And I press "Make a room for each group"
    When I follow "Who is in"
    Then I should see "Marco O'Neill"
    And I should see "0 of 3 are in"
    And the page should meet accessibility standards
    And I click on "HG F 30" "link" in the ".roomcode-choices" "css_element"
    And I should not see "Marco O'Neill"
    And I press "Open the door: HG F 30"
    And I should see "The door is open"
    And the student "second" has scanned the code of the quiz "Midterm: beams & trusses"
    And I wait until "1 of 2 are in" "text" exists
    And I should not see "Aylin Frei"
    And I press "In 1"
    And I should see "Aylin Frei"
    And I should not see "Jonas Huber"
    And I set the field "Name or student number" to "jonas"
    And I should see "Jonas Huber"
    And I set the field "Name or student number" to "nobody"
    And I should see "Nobody with this name or number."

  @javascript
  Scenario: Let somebody start without a code
    Given I follow "Rooms"
    And I click on "Without a code" "link"
    And I set the field "People" to "Jonas Huber"
    And I set the field "Reason" to "Takes the quiz in Lausanne"
    When I press "Let them start without a code"
    Then I should see "Takes the quiz in Lausanne"
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as third
    And I press "Attempt quiz"
    And I should see "The beam bends at the end."
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as lecturer
    And I follow "Rooms"
    And I click on "Without a code" "link"
    And I press "Remove: Jonas Huber"
    And I should not see "Takes the quiz in Lausanne"

  Scenario: Come in with a paper code
    Given I follow "Rooms"
    And I click on "Paper codes" "link"
    And I set the field "How many" to "0"
    And I press "Make codes to print"
    And I should see "Please choose a number from 1 to 300."
    And I set the field "How many" to "1"
    And I press "Make codes to print"
    And I should see "These codes are shown only now."
    And I keep the paper code
    And I follow "Back"
    And I should see "0 of 1 used"
    And the doors of the quiz "Midterm: beams & trusses" are open
    And I am on the "Midterm: beams & trusses" "quiz activity" page logged in as student
    And I press "Attempt quiz"
    When I type the paper code
    And I press "Start attempt"
    Then I should see "The beam bends at the end."
