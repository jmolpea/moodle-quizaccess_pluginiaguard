@quizaccess @quizaccess_pluginiaguard
Feature: Protect a quiz with Pluginia Exam Guard
  In order to supervise an exam without asking students to install anything
  As a teacher
  I need to switch the protection on in the settings of the quiz and choose its options

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tina      | Teacher  |
      | student1 | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | name   | course | idnumber |
      | quiz     | Quiz 1 | C1     | quiz1    |

  Scenario: A teacher switches the protection on and the quiz page says so
    Given I am on the "Quiz 1" "quiz activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | Pluginia Exam Guard             | Yes |
      | Camera pictures                 | 1   |
      | Lock after this many violations | 3   |
    And I press "Save and display"
    Then I should see "This quiz is protected by Pluginia Exam Guard"
    And I should see "Exam Guard report"
    And I should see "Exam Guard live panel"
    And I am on the "Quiz 1" "quiz activity editing" page
    And the following fields match these values:
      | Pluginia Exam Guard             | Yes |
      | Camera pictures                 | 1   |
      | Lock after this many violations | 3   |

  Scenario: A teacher chooses what the camera and the microphone watch
    Given I am on the "Quiz 1" "quiz activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | Pluginia Exam Guard                     | Yes |
      | Camera pictures                         | 1   |
      | Watch the direction of the head         | 1   |
      | Look for a phone or another person      | 1   |
      | Listen for voices (nothing is recorded) | 1   |
    And I press "Save and display"
    And I am on the "Quiz 1" "quiz activity editing" page
    Then the following fields match these values:
      | Watch the direction of the head         | 1 |
      | Look for a phone or another person      | 1 |
      | Listen for voices (nothing is recorded) | 1 |
    And I should not see "Review with AI"

  Scenario: The review with AI can be chosen only when the site allows it
    Given the following config values are set as admin:
      | aienabled | 1        | quizaccess_pluginiaguard |
      | aiapikey  | test-key | quizaccess_pluginiaguard |
    And I am on the "Quiz 1" "quiz activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | Pluginia Exam Guard | Yes                                 |
      | Review with AI      | Every day, the sessions with alerts |
    And I press "Save and display"
    And I am on the "Quiz 1" "quiz activity editing" page
    Then the field "Review with AI" matches value "Every day, the sessions with alerts"

  Scenario: The limit of violations must be a sensible number
    Given I am on the "Quiz 1" "quiz activity editing" page logged in as teacher1
    When I set the following fields to these values:
      | Pluginia Exam Guard             | Yes   |
      | Lock after this many violations | 99999 |
    And I press "Save and display"
    Then I should see "Enter a number between 0 and 9999"

  Scenario: A quiz without the protection shows nothing about it
    When I am on the "Quiz 1" "quiz activity" page logged in as student1
    Then I should not see "Pluginia Exam Guard"

  Scenario: Switching the protection off removes the notice from the quiz page
    Given the following "activities" exist:
      | activity | name   | course | idnumber | pluginiaguard_enabled |
      | quiz     | Quiz 2 | C1     | quiz2    | 1                     |
    And I am on the "Quiz 2" "quiz activity editing" page logged in as teacher1
    When I set the field "Pluginia Exam Guard" to "No"
    And I press "Save and display"
    Then I should not see "This quiz is protected by Pluginia Exam Guard"
