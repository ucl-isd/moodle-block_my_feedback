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

namespace block_my_feedback\local;

use core_course\external\course_summary_exporter;
use core_user;
use moodle_page;
use moodle_url;
use report_feedback_tracker\local\helper as feedback_tracker_helper;
use report_feedback_tracker\local\module_helper;
use stdClass;
use user_picture;

/**
 * Builds the student's recent feedback list.
 *
 * @package    block_my_feedback
 * @copyright  2023 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Stuart Lamour <s.lamour@ucl.ac.uk>
 * @author     Matthias Opitz <m.opitz@ucl.ac.uk>
 */
class student {
    /** @var moodle_page The page displaying the block. */
    private moodle_page $page;

    /**
     * Initialise the page used to render user pictures.
     *
     * @param moodle_page $page The page displaying the block.
     */
    public function __construct(moodle_page $page) {
        $this->page = $page;
    }

    /**
     * Return if user has required student role at all.
     *
     * @param stdClass $user User to check.
     * @return bool
     */
    public function is_student(stdClass $user): bool {
        global $DB;

        $sql = "SELECT ra.id
                  FROM {role_assignments} ra
                  JOIN {role} r ON r.id = ra.roleid
                 WHERE ra.userid = :userid
                   AND r.archetype = :archetype";
        return $DB->record_exists_sql($sql, ['userid' => $user->id, 'archetype' => 'student']);
    }

    /**
     * Get my feedback for a user.
     *
     * Return the user's most recent feedback, up to the display limit.
     *
     * @param stdClass $user
     * @param array $courses User's enrolled courses indexed by course ID.
     * @return array|null feedback items.
     */
    public function fetch_feedback(stdClass $user, array $courses): ?array {
        global $DB;

        $feedbacks = [];
        $modinfos = [];
        $modulehelpers = [];
        $courserecords = [];

        foreach ($this->get_submissions($user, $courses) as $submission) {
            $modinfos[$submission->course] ??= get_fast_modinfo($submission->course);
            $cms = $modinfos[$submission->course]->get_instances_of($submission->modname);
            $cm = $cms[$submission->instance] ?? null;

            if (!$cm || !$cm->uservisible) {
                continue;
            }

            $modulehelpers[$cm->id] ??= module_helper::create($cm);
            $modulehelper = $modulehelpers[$cm->id];
            $courserecords[$submission->course] ??= $DB->get_record('course', ['id' => $submission->course], '*', MUST_EXIST);
            $course = $courserecords[$submission->course];
            $feedbackdata = $modulehelper->build_student_feedback_data($submission, $course);

            if (!$feedbackdata) {
                continue;
            }

            $feedback = new stdClass();
            $feedback->releaseddate = date('jS M', $submission->lastmodified);
            $feedback->name = $submission->name;
            $feedback->url = new moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]);
            $feedback->coursename = $course->fullname;

            if (!$feedbackdata->hidegrader && ($grader = core_user::get_user($submission->grader))) {
                $feedback->tutorname = fullname($grader);
                if (empty($grader->picture) && ($initials = core_user::get_initials($grader)) !== '') {
                    $feedback->initials = $initials;
                } else {
                    $userpicture = new user_picture($grader);
                    $userpicture->size = 50;
                    $feedback->icon = $userpicture->get_url($this->page)->out(false);
                }
            } else {
                // Otherwise return course image.
                $course->image ??= course_summary_exporter::get_course_image($course);
                $feedback->icon = $course->image;
                $feedback->iscourseimage = true;
            }

            $feedbacks[] = $feedback;
            if (count($feedbacks) === course::ITEMS_PER_LIST) {
                break;
            }
        }

        return $feedbacks ?: null;
    }

    /**
     * Get candidate submissions from supported module types for a user that are no older than 3 months.
     * Activity visibility is checked when the feedback is displayed.
     *
     * @param stdClass $user
     * @param array $courses User's enrolled courses indexed by course ID.
     * @return array
     * @throws \coding_exception
     */
    public function get_submissions(stdClass $user, array $courses): array {
        global $DB;

        $since = strtotime('-3 month');
        $supported = $this->get_supported_types();
        $currentcourses = [];
        foreach ($courses as $course) {
            if (course::is_visible_and_current($course)) {
                $currentcourses[$course->id] = true;
            }
        }
        if (!$currentcourses || !$supported) {
            return [];
        }

        $now = \core\di::get(\core\clock::class)->time();
        [$modulesql, $moduleparams] = $DB->get_in_or_equal($supported, SQL_PARAMS_NAMED, 'module');
        [$coursesql, $courseparams] = $DB->get_in_or_equal(array_keys($currentcourses), SQL_PARAMS_NAMED, 'course');
        $params = $moduleparams + $courseparams + [
            'userid' => $user->id,
            'since' => $since,
            'now1' => $now,
            'now2' => $now,
            'now3' => $now,
        ];

        // Match module_helper::get_student_feedback_grade_records() in one query for all candidate modules.
        $sql = "SELECT gg.id AS gradeid,
                       gi.courseid AS course,
                       gi.itemmodule AS modname,
                       gi.iteminstance AS instance,
                       gi.itemname AS name,
                       gg.userid AS userid,
                       gg.usermodified AS grader,
                       gg.timemodified AS lastmodified
                  FROM {grade_grades} gg
                  JOIN {grade_items} gi ON gg.itemid = gi.id
                 WHERE gg.userid = :userid
                   AND (gg.finalgrade IS NOT NULL OR gg.feedback IS NOT NULL)
                   AND gg.timemodified BETWEEN :since AND :now1
                   AND (gg.hidden = 0 OR (gg.hidden > 1 AND gg.hidden <= :now3))
                   AND gi.courseid $coursesql
                   AND gi.itemmodule $modulesql
                   AND (gi.hidden = 0 OR (gi.hidden > 1 AND gi.hidden <= :now2))
              ORDER BY gg.timemodified DESC";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Return an array of supported module types.
     *
     * @return string[]
     */
    public function get_supported_types(): array {
        $types = [
            'assign',
            'coursework',
            'lesson',
            'manual',
            'quiz',
            'turnitintooltwo',
            'workshop',
        ];

        return array_values(array_filter($types, [feedback_tracker_helper::class, 'is_supported_module']));
    }
}
