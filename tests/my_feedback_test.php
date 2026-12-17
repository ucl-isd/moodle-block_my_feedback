<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace block_my_feedback;

use advanced_testcase;
use block_my_feedback\local\marker;
use block_my_feedback\local\student;
use context_course;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversMethod(student::class, 'get_submissions')]
#[CoversMethod(student::class, 'fetch_feedback')]
#[CoversMethod(student::class, 'is_student')]
#[CoversMethod(marker::class, 'dates_in_range')]
#[CoversMethod(marker::class, 'is_marker')]
/**
 * PHPUnit block_my_feedback tests
 *
 * @covers \block_my_feedback\local\student::get_submissions
 * @covers \block_my_feedback\local\student::fetch_feedback
 * @covers \block_my_feedback\local\student::is_student
 * @covers \block_my_feedback\local\marker::dates_in_range
 * @covers \block_my_feedback\local\marker::is_marker
 *
 * @package    block_my_feedback
 * @category   test
 * @copyright  2023 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Stuart Lamour <s.lamour@ucl.ac.uk>
 * @author     Matthias Opitz <m.opitz@ucl.ac.uk>
 */
final class my_feedback_test extends advanced_testcase {
    /** @var \stdClass The course used in tests. */
    private \stdClass $course;

    /** @var \stdClass The first student used in tests. */
    private \stdClass $student1;

    /** @var \stdClass The second student used in tests. */
    private \stdClass $student2;

    /** @var \stdClass The teacher used in tests. */
    private \stdClass $teacher;

    /** @var student The feedback service used in tests. */
    private student $studentfeedback;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('supportassign', 1, 'report_feedback_tracker');
        set_config('supportquiz', 1, 'report_feedback_tracker');

        $this->course = $this->getDataGenerator()->create_course();
        $this->student1 = $this->getDataGenerator()->create_user();
        $this->student2 = $this->getDataGenerator()->create_user();
        $this->teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->student1->id, $this->course->id, 'student');
        $this->getDataGenerator()->enrol_user($this->student2->id, $this->course->id, 'student');
        $this->getDataGenerator()->enrol_user($this->teacher->id, $this->course->id, 'teacher');

        $assignment = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'Test assignment',
        ]);
        $cm = get_coursemodule_from_instance('assign', $assignment->id, $this->course->id);
        $this->getDataGenerator()->get_plugin_generator('mod_assign')->create_submission([
            'cmid' => $cm->id,
            'userid' => $this->student1->id,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            'latest' => 1,
        ]);
        $gradeitem = $this->getDataGenerator()->create_grade_item([
            'courseid' => $this->course->id,
            'itemmodule' => 'assign',
            'iteminstance' => $assignment->id,
            'itemname' => 'Test assignment',
        ]);
        foreach ([$this->student1, $this->student2] as $user) {
            $this->getDataGenerator()->create_grade_grade([
                'itemid' => $gradeitem->id,
                'userid' => $user->id,
                'grade' => 80,
                'usermodified' => $this->teacher->id,
                'timemodified' => time() - HOURSECS,
            ]);
        }

        $quiz = $this->getDataGenerator()->create_module('quiz', [
            'course' => $this->course->id,
            'name' => 'Test quiz',
        ]);
        $gradeitem = $this->getDataGenerator()->create_grade_item([
            'courseid' => $this->course->id,
            'itemmodule' => 'quiz',
            'iteminstance' => $quiz->id,
            'itemname' => 'Test quiz',
        ]);
        $this->getDataGenerator()->create_grade_grade([
            'itemid' => $gradeitem->id,
            'userid' => $this->student1->id,
            'grade' => 50,
            'usermodified' => $this->teacher->id,
            'timemodified' => time() - DAYSECS,
        ]);

        $page = new \moodle_page();
        $page->set_context(context_course::instance($this->course->id));
        $page->set_pagelayout('course');
        $this->studentfeedback = new student($page);
    }

    /**
     * Students and configured markers are recognised by their roles.
     */
    public function test_student_and_marker_roles(): void {
        global $DB;

        $this->assertTrue($this->studentfeedback->is_student($this->student1));
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'ucltutor']);
        if (!$roleid) {
            $roleid = create_role('UCL tutor', 'ucltutor', '', 'teacher');
        }
        role_assign($roleid, $this->teacher->id, context_course::instance($this->course->id)->id);
        $this->setUser($this->teacher);
        $this->assertTrue((new marker())->is_marker());
    }

    /**
     * Supported submissions are returned for each student.
     */
    public function test_get_submissions(): void {
        $courses = enrol_get_all_users_courses($this->student1->id, true, ['enddate']);
        $submissions = $this->studentfeedback->get_submissions($this->student1, $courses);
        $this->assertContains('Test assignment', array_column($submissions, 'name'));
        $this->assertContains('Test quiz', array_column($submissions, 'name'));
        foreach ($submissions as $submission) {
            $this->assertEquals($this->student1->id, $submission->userid);
        }

        $courses = enrol_get_all_users_courses($this->student2->id, true, ['enddate']);
        $submissions = $this->studentfeedback->get_submissions($this->student2, $courses);
        $this->assertContains('Test assignment', array_column($submissions, 'name'));
    }

    /**
     * A recent submission or feedback deadline is within range.
     */
    public function test_dates_in_range(): void {
        $now = time();
        $this->assertTrue(marker::dates_in_range(strtotime('-4 month'), $now));
        $this->assertTrue(marker::dates_in_range($now, $now + DAYSECS));
    }

    /**
     * Submissions are returned from multiple enrolled courses.
     */
    public function test_get_submissions_from_multiple_courses(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->student1->id, $course->id, 'student');
        $assignment = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'name' => 'Other assignment',
        ]);
        $gradeitem = $this->getDataGenerator()->create_grade_item([
            'courseid' => $course->id,
            'itemmodule' => 'assign',
            'iteminstance' => $assignment->id,
            'itemname' => 'Other assignment',
        ]);
        $this->getDataGenerator()->create_grade_grade([
            'itemid' => $gradeitem->id,
            'userid' => $this->student1->id,
            'grade' => 75,
            'usermodified' => $this->teacher->id,
            'timemodified' => time() - HOURSECS,
        ]);

        $courses = enrol_get_all_users_courses($this->student1->id, true, ['enddate']);
        $submissions = $this->studentfeedback->get_submissions($this->student1, $courses);
        $this->assertContains($this->course->id, array_column($submissions, 'course'));
        $this->assertContains($course->id, array_column($submissions, 'course'));
    }

    /**
     * Released feedback includes the assignment and its course.
     */
    public function test_fetch_feedback(): void {
        $this->setUser($this->student1);
        $courses = enrol_get_all_users_courses($this->student1->id, true, ['enddate']);
        $feedback = $this->studentfeedback->fetch_feedback($this->student1, $courses);
        $this->assertNotEmpty($feedback);
        $this->assertContains('Test assignment', array_column($feedback, 'name'));
        $this->assertContains($this->course->fullname, array_column($feedback, 'coursename'));
    }
}
