@block @block_my_feedback
Feature: Markers see their allocated submissions

  Scenario: A marker sees an allocated assignment and a completed quiz.
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "roles" exist:
      | shortname          | name               | archetype |
      | uclnoneditingtutor | uclnoneditingtutor | teacher   |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | 1        |
      | student1 | Student   | 1        |
    And the following "course enrolments" exist:
      | user     | course | role               |
      | teacher1 | C1     | uclnoneditingtutor |
      | student1 | C1     | student            |
    And the following "activity" exists:
      | activity                            | assign          |
      | name                                | Test assignment |
      | course                              | C1              |
      | duedate                             | ##tomorrow##    |
      | assignsubmission_onlinetext_enabled | 1               |
      | markingworkflow                     | 1               |
      | markingallocation                   | 1               |
      | submissiondrafts                    | 0               |
      | assessment_type                     | 1               |
    And the following "mod_assign > submissions" exist:
      | assign          | user     | onlinetext |
      | Test assignment | student1 | Submission |
    And I allocate the following markers for assignment "Test assignment":
      | Student  | Marker   |
      | student1 | teacher1 |
    And the following "blocks" exist:
      | blockname   | contextlevel | reference | pagetypepattern | defaultregion | defaultweight |
      | my_feedback | system       |           | my-index        | content       | 0             |

    And the following "activity" exists:
      | activity        | quiz          |
      | name            | Test quiz     |
      | course          | C1            |
      | timeclose       | ##tomorrow##  |
      | assessment_type | 1             |
    And the following "question categories" exist:
      | contextlevel | reference | name      |
      | Course       | C1        | Questions |
    And the following "questions" exist:
      | questioncategory | qtype | name   | questiontext |
      | Questions        | essay | Essay1 | Question     |
    And quiz "Test quiz" contains the following questions:
      | question | page |
      | Essay1   | 1    |
    And user "student1" has attempted "Test quiz" with responses:
      | slot | response |
      | 1    | Answer   |
    When I am logged in as "teacher1"
    And I follow "Dashboard"
    Then I should see "Test assignment" in the "My feedback" "block"
    And I should see "Test quiz" in the "My feedback" "block"
