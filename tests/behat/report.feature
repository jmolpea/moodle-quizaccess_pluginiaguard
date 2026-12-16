@quizaccess @quizaccess_pluginiaguard
Feature: Review the sessions of a protected quiz
  In order to decide which exams deserve a closer look
  As a teacher
  I need a report of the sessions with their integrity score, their evidence and the actions on them

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Tina      | Teacher  |
      | student1 | Sam       | Student  |
      | student2 | Olga      | Other    |
      | student3 | Lena      | Locked   |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | student3 | C1     | student        |
    And the following "activities" exist:
      | activity | name   | course | idnumber | pluginiaguard_enabled |
      | quiz     | Quiz 1 | C1     | quiz1    | 1                     |
    And the following "quizaccess_pluginiaguard > sessions" exist:
      | quiz   | user     | state  | violations | events                                                |
      | Quiz 1 | student1 | ended  | 0          |                                                       |
      | Quiz 1 | student2 | ended  | 4          | focus_lost,focus_lost,webdriver,paste,screen_extended |
      | Quiz 1 | student3 | locked | 6          | fullscreen_exit,fullscreen_exit,focus_lost            |

  Scenario: The report lists every session with its score
    Given I am on the "Quiz 1" "quiz activity" page logged in as teacher1
    When I follow "Exam Guard report"
    Then I should see "Each row is one session in the secure exam page."
    And I should see "High" in the "Sam Student" "table_row"
    And I should see "No signs" in the "Sam Student" "table_row"
    And I should see "Ended" in the "Sam Student" "table_row"
    And I should see "Low" in the "Olga Other" "table_row"
    And I should see "Likely automated" in the "Olga Other" "table_row"
    And I should see "Locked" in the "Lena Locked" "table_row"
    And "Unlock" "link" should exist in the "Lena Locked" "table_row"
    And "Unlock" "link" should not exist in the "Sam Student" "table_row"
    And I should not see "AI opinion"

  Scenario: A teacher asks the AI for an opinion on one session
    Given the following config values are set as admin:
      | aienabled | 1        | quizaccess_pluginiaguard |
      | aiapikey  | test-key | quizaccess_pluginiaguard |
    And the following "activities" exist:
      | activity | name   | course | idnumber | pluginiaguard_enabled | pluginiaguard_aireview |
      | quiz     | Quiz 2 | C1     | quiz2    | 1                     | 1                      |
    And the following "quizaccess_pluginiaguard > sessions" exist:
      | quiz   | user     | state | violations | events     |
      | Quiz 2 | student2 | ended | 1          | focus_lost |
    And I am on the "Quiz 2" "quiz activity" page logged in as teacher1
    And I follow "Exam Guard report"
    And I should see "AI opinion"
    When I click on "View evidence" "link" in the "Olga Other" "table_row"
    Then I should see "This session has not been reviewed with AI."
    And I follow "Ask the AI for an opinion"
    And I should see "You are about to send the chosen sessions (1) to the AI service"
    And I should see "it changes neither the grade nor the state of the exam"
    And I press "Send to the AI service"
    And I should see "Sessions sent to the review with AI: 1"
    And I should see "Waiting" in the "Olga Other" "table_row"

  Scenario: The evidence of a session shows what happened in it
    Given I am on the "Quiz 1" "quiz activity" page logged in as teacher1
    And I follow "Exam Guard report"
    When I click on "View evidence" "link" in the "Olga Other" "table_row"
    Then I should see "Olga Other"
    And I should see "Likely automated"
    And I should see "Left the exam (another window, tab or program)"
    And I should see "Times the student left the exam"
    And I should see "Violation"

  Scenario: A teacher unlocks a locked session after confirming
    Given I am on the "Quiz 1" "quiz activity" page logged in as teacher1
    And I follow "Exam Guard report"
    When I click on "Unlock" "link" in the "Lena Locked" "table_row"
    Then I should see "Unlock the session of Lena Locked?"
    And I press "Unlock"
    And I should see "The session has been unlocked."
    And I should see "Ended" in the "Lena Locked" "table_row"
    And "Unlock" "link" should not exist in the "Lena Locked" "table_row"

  Scenario: A teacher deletes a session with its evidence after confirming
    Given I am on the "Quiz 1" "quiz activity" page logged in as teacher1
    And I follow "Exam Guard report"
    When I click on "Delete" "link" in the "Olga Other" "table_row"
    Then I should see "Delete this session of Olga Other with all its events and pictures?"
    And I press "Delete"
    And I should see "The session and its evidence have been deleted."
    And I should not see "Olga Other"
    And I should see "Sam Student"

  Scenario: Cancelling the confirmation changes nothing
    Given I am on the "Quiz 1" "quiz activity" page logged in as teacher1
    And I follow "Exam Guard report"
    When I click on "Delete" "link" in the "Olga Other" "table_row"
    And I press "Cancel"
    Then I should see "Olga Other"

  @javascript
  Scenario: The live panel shows who is taking the exam now
    Given the following "quizaccess_pluginiaguard > sessions" exist:
      | quiz   | user     | state  | violations |
      | Quiz 1 | student1 | active | 2          |
    And I am on the "Quiz 1" "quiz activity" page logged in as teacher1
    When I follow "Exam Guard live panel"
    Then I should see "Students who have the secure exam page open now."
    And I should see "Sam Student"
    And I should see "Connected"
    And I should see "violations: 2"
    And I should see "Lena Locked"
    And I should not see "Olga Other"
