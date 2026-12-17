@block @block_my_feedback
Feature: Students see released feedback

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "custom field categories" exist:
      | name | component   | area   | itemid |
      | CLC  | core_course | course | 0      |
    And the following "custom fields" exist:
      | name        | shortname   | category | type |
      | Course Year | course_year | CLC      | text |
    And the following "courses" exist:
      | fullname | shortname | customfield_course_year |
      | Course 1 | C1        | ##now##%Y##             |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | teacher1 | C1     | teacher |
      | student1 | C1     | student |
    And the following "blocks" exist:
      | blockname   | contextlevel | reference | pagetypepattern | defaultregion | defaultweight |
      | my_feedback | system       |           | my-index        | content       | 0             |

  @skip_if_component_missing_mod_coursework
  Scenario: A student sees released coursework feedback and its marker
    Given the following config values are set as admin:
      | supportcoursework | 1 | report_feedback_tracker |
      | enabled           | 1 | local_assess_type       |
    And the following "activity" exists:
      | activity          | coursework      |
      | course            | C1              |
      | name              | Test coursework |
      | assessment_type   | 1               |
      | deadline          | ##tomorrow##    |
      | numberofmarkers   | 1               |
      | assessoranonymity | 0               |
    And the following "mod_coursework > submissions" exist:
      | allocatable | coursework      | finalisedstatus |
      | student1    | Test coursework | 1               |
    And the following "mod_coursework > feedbacks" exist:
      | allocatable | coursework      | assessor | stageidentifier | grade | feedbackcomment | finalised |
      | student1    | Test coursework | teacher1 | assessor_1      | 58    | Blah            | 1         |

    And I am on the "Test coursework" "coursework activity" page logged in as "admin"
    And I follow "Release the marks"

    When I am logged in as "student1"
    And I follow "Dashboard"
    Then I should see "Test coursework" in the "My feedback" "block"
    And I should see "Admin User" in the "My feedback" "block"

  Scenario: A student sees assignment feedback
    Given the following config values are set as admin:
      | supportassign | 1 | report_feedback_tracker |
    And the following "activity" exists:
      | activity                            | assign          |
      | name                                | Test assignment |
      | course                              | C1              |
      | assignsubmission_onlinetext_enabled | 1               |
      | submissiondrafts                    | 0               |
    And the following "mod_assign > submissions" exist:
      | assign          | user     | onlinetext |
      | Test assignment | student1 | Submission |
    And the following "grade grades" exist:
      | gradeitem       | user     | grade |
      | Test assignment | student1 | 50    |
    When I am logged in as "student1"
    And I follow "Dashboard"
    Then I should see "Test assignment" in the "My feedback" "block"
