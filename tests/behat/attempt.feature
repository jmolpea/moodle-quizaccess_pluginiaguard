@quizaccess @quizaccess_pluginiaguard
Feature: A protected quiz is taken only in the secure exam page
  In order to trust the result of an exam
  As a teacher
  I need the quiz to refuse any attempt that does not come from the secure exam page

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
      | activity | name   | course | idnumber | pluginiaguard_enabled | pluginiaguard_lockdown | pluginiaguard_camera | pluginiaguard_showwarnings | pluginiaguard_maxviolations |
      | quiz     | Quiz 1 | C1     | quiz1    | 1                     | 1                      | 1                    | 1                          | 5                           |
    And the following "question categories" exist:
      | contextlevel    | reference | name           |
      | Activity module | quiz1     | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext    |
      | Test questions   | truefalse | TF1  | First question  |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | TF1      | 1    |

  Scenario: The quiz sends the student to the secure exam page and refuses to start outside it
    Given I am on the "Quiz 1" "quiz activity" page logged in as student1
    And I should see "This quiz is protected by Pluginia Exam Guard"
    When I press "Attempt quiz"
    Then I should see "It is taken in a secure exam page"
    And I should see "Open the secure exam page"
    And I press "Start attempt"
    And I should see "This quiz can only be taken in the secure exam page."
    And I should not see "First question"

  Scenario: The secure exam page explains what is recorded before anything starts
    Given I am on the "Quiz 1" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    When I follow "Open the secure exam page"
    Then I should see "This exam is supervised. Read how before you go on."
    And I should see "The exam is taken in full screen"
    And I should see "Your camera takes pictures of you at intervals"
    And I should see "After 5 violations the exam is locked until a teacher unlocks it."
    And I should see "It never records what you type."
    And I should see "What you must not do"
    And I should see "Use a phone, a tablet, another computer or a smartwatch."
    And I should see "What happens if a rule is broken"
    And I should see "a notice is not an accusation"
    And I should see "does not lock the exam by itself"
    And I should see "A teacher reviews what was recorded, can see the pictures, and decides."
    And I should not see "Pictures of your whole screen are taken"
    And I should not see "Your microphone is used to notice voices"
    And I should not see "Your teacher may ask an AI service"
    And I should not see "First question"

  Scenario: The rules name everything that the camera and the microphone watch
    Given the following "activities" exist:
      | activity | name   | course | idnumber | pluginiaguard_enabled | pluginiaguard_camera | pluginiaguard_gaze | pluginiaguard_objects | pluginiaguard_micro |
      | quiz     | Quiz 3 | C1     | quiz3    | 1                     | 1                    | 1                  | 1                     | 1                   |
    And the following "question categories" exist:
      | contextlevel    | reference | name            |
      | Activity module | quiz3     | Third questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext   |
      | Third questions  | truefalse | TF3  | Third question |
    And quiz "Quiz 3" contains the following questions:
      | question | page |
      | TF3      | 1    |
    And I am on the "Quiz 3" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    When I follow "Open the secure exam page"
    Then I should see "Your browser follows, on your own device, where your head points"
    And I should see "for a mobile phone or another person"
    And I should see "Your microphone is used to notice voices"
    And I should see "Keep silent. Do not read the questions aloud."
    And I should see "Look to one side again and again"
    And I should see "This exam is not locked automatically"
    And I should not see "The exam is taken in full screen"
    And I should not see "Third question"

  @javascript
  Scenario: The checks cannot start until the student accepts the conditions
    # A quiz that asks for nothing that needs a secure (HTTPS) page, so that it runs on any test site.
    Given the following "activities" exist:
      | activity | name   | course | idnumber | pluginiaguard_enabled | pluginiaguard_lockdown |
      | quiz     | Quiz 2 | C1     | quiz2    | 1                     | 1                      |
    And the following "question categories" exist:
      | contextlevel    | reference | name            |
      | Activity module | quiz2     | Other questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name | questiontext    |
      | Other questions  | truefalse | TF2  | Second question |
    And quiz "Quiz 2" contains the following questions:
      | question | page |
      | TF2      | 1    |
    And I am on the "Quiz 2" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    When I click on "Open the secure exam page" "link"
    Then I should see "This exam is supervised. Read how before you go on."
    And the "Continue" "button" should be disabled
    And I click on "I have read this and I agree to take the exam under these conditions." "checkbox"
    And the "Continue" "button" should be enabled
    And I press "Continue"
    And I should see "Before you start"
    And I should see "Start the exam"
    And I should not see "Second question"

  Scenario: A student whose session is locked cannot go on until a teacher unlocks it
    Given the following "quizaccess_pluginiaguard > sessions" exist:
      | quiz   | user     | state  | violations |
      | Quiz 1 | student1 | locked | 5          |
    When I am on the "Quiz 1" "quiz activity" page logged in as student1
    Then I should see "Your exam has been locked by Pluginia Exam Guard"
    And I should not see "Attempt quiz"
