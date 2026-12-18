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

use context;
use core_course\external\course_summary_exporter;
use local_assess_type\assess_type;
use moodle_url;
use report_feedback_tracker\local\helper as feedback_tracker_helper;
use report_feedback_tracker\local\module_helper;
use stdClass;

/**
 * Builds the marker's outstanding marking list.
 *
 * @package    block_my_feedback
 * @copyright  2023 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Stuart Lamour <s.lamour@ucl.ac.uk>
 * @author     Matthias Opitz <m.opitz@ucl.ac.uk>
 */
class marker {
    /** @var array<int, stdClass>|null Context IDs where the user has a marker role. */
    private ?array $markerassignmentcontexts = null;

    /**
     * Whether the user has a marker role.
     *
     * @return bool
     */
    public function is_marker(): bool {
        return !empty($this->get_marker_assignment_contexts());
    }

    /**
     * Return if user has required marker role in given course.
     *
     * @param stdClass $course
     * @return bool
     */
    private function is_course_marker(stdClass $course): bool {
        $assignments = $this->get_marker_assignment_contexts();
        if (!$assignments) {
            return false;
        }

        // As with user_has_role_assignment(), roles inherited from parent contexts count.
        $context = context::instance_by_id($course->ctxid);
        foreach ($context->get_parent_context_ids(true) as $contextid) {
            if (isset($assignments[$contextid])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Load the current user's marker role assignment contexts once per block instance.
     *
     * @return array<int, stdClass>
     */
    private function get_marker_assignment_contexts(): array {
        global $DB, $USER;

        if ($this->markerassignmentcontexts !== null) {
            return $this->markerassignmentcontexts;
        }

        $this->markerassignmentcontexts = $DB->get_records_sql(
            "SELECT DISTINCT ra.contextid
               FROM {role_assignments} ra
               JOIN {role} r ON r.id = ra.roleid
              WHERE ra.userid = :userid
                AND r.shortname IN (:role1, :role2, :role3, :role4)",
            [
                'userid' => $USER->id,
                'role1' => 'ucltutor',
                'role2' => 'uclnoneditingtutor',
                'role3' => 'uclnoneditingtutor_noemail',
                'role4' => 'uclleader',
            ]
        );
        return $this->markerassignmentcontexts;
    }

    /**
     * Return marking for a user.
     *
     * @param array $courses Current user's enrolled courses indexed by course ID.
     * @return array|null
     */
    public function fetch_marking(array $courses): ?array {
        $markercourses = [];
        foreach ($courses as $course) {
            if (!course::is_visible_and_current($course)) {
                continue;
            }
            if (!$this->is_course_marker($course)) {
                continue;
            }
            $markercourses[$course->id] = $course;
        }
        if (!$markercourses) {
            return null;
        }

        $summatives = assess_type::get_cmids_for_courses_by_type(
            array_keys($markercourses),
            assess_type::ASSESS_TYPE_SUMMATIVE
        );
        $candidates = [];
        $cmsbycourse = [];
        $modulehelpers = [];
        foreach ($summatives as $summative) {
            $courseid = $summative->courseid;
            if (!isset($cmsbycourse[$courseid])) {
                $cmsbycourse[$courseid] = get_fast_modinfo($courseid)->get_cms();
            }
            $mod = $cmsbycourse[$courseid][$summative->cmid] ?? null;
            if (!$mod || !feedback_tracker_helper::is_supported_module($mod->modname)) {
                continue;
            }

            if (!$mod->visible) {
                continue;
            }
            // Cache grade items and academic year per course while iterating the flattened assessment list.
            $gradeitemsbycourse[$courseid] ??= feedback_tracker_helper::get_gradeitems_with_overrides($courseid);
            $academicyearbycourse[$courseid] ??= feedback_tracker_helper::get_academic_year($courseid);
            $gradeitems = $gradeitemsbycourse[$courseid];
            $modulegradeitem = $gradeitems["$mod->modname-$mod->instance-"] ?? null;
            if (empty($modulegradeitem->gradeitemid) && $mod->modname === 'assign') {
                // Exclude assignments without a grade item from the marker list.
                continue;
            }

            $modulehelpers[$mod->id] ??= module_helper::create($mod);
            $modulehelper = $modulehelpers[$mod->id];
            foreach ($modulehelper->get_marking_targets() as $target) {
                if (!$target->duedate) {
                    continue;
                }

                $targetpartid = $target->partid ?: '';
                $targetkey = "$mod->modname-$mod->instance-$targetpartid";
                $gradeitem = $gradeitems[$targetkey] ?? (object) ['gradeitemid' => 0];
                $targetgradeitem = (object) [
                    'id' => (int) ($gradeitem->gradeitemid ?? 0),
                    'courseid' => $courseid,
                ];
                if (!empty($gradeitem->feedbackduedate)) {
                    $targetgradeitem->feedbackduedate = (int) $gradeitem->feedbackduedate;
                }
                $feedbackduedate = feedback_tracker_helper::get_feedbackduedate(
                    $targetgradeitem,
                    (int) $target->duedate,
                    $academicyearbycourse[$courseid]
                );
                if (!self::dates_in_range((int) $target->duedate, $feedbackduedate)) {
                    continue;
                }

                $candidates[] = (object) [
                    'course' => $markercourses[$courseid],
                    'mod' => $mod,
                    'modulehelper' => $modulehelper,
                    'target' => $target,
                    'feedbackduedate' => $feedbackduedate,
                ];
            }
        }

        // Expensive missing-grade counts are only needed until the display limit is reached.
        usort($candidates, static fn($a, $b): int => $a->feedbackduedate <=> $b->feedbackduedate);
        $marking = [];
        foreach ($candidates as $candidate) {
            $course = $candidate->course;
            $mod = $candidate->mod;
            $target = $candidate->target;
            $assess = new stdClass();
            $assess->name = $mod->name;
            $assess->coursename = $course->fullname;
            $assess->requiremarking = $candidate->modulehelper->count_missing_grades(markeronly: true);
            if ($assess->requiremarking === 0) {
                continue;
            }
            $assess->duedate = date('jS M', $candidate->feedbackduedate);

            if (!empty($target->partname)) {
                $assess->name .= ' ' . $target->partname;
            }
            $assess->url = new moodle_url('/mod/' . $mod->modname . '/view.php', ['id' => $mod->id]);
            $course->image ??= course_summary_exporter::get_course_image($course);
            $assess->icon = $course->image;
            $assess->iscourseimage = true;
            $marking[] = $assess;
            if (count($marking) === course::ITEMS_PER_LIST) {
                break;
            }
        }

        return $marking ?: null;
    }

    /**
     * Return whether either date falls in the display range.
     *
     * @param int $submissionduedate
     * @param int $feedbackduedate
     * @return bool
     */
    public static function dates_in_range(int $submissionduedate, int $feedbackduedate): bool {
        if ($feedbackduedate === 0) {
            return false;
        }

        $startdate = strtotime('-2 month');
        $cutoffdate = strtotime('+1 month');

        return ($submissionduedate >= $startdate && $submissionduedate <= $cutoffdate) ||
            ($feedbackduedate >= $startdate && $feedbackduedate <= $cutoffdate);
    }
}
