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

/**
 * Steps definitions.
 *
 * @package    block_my_feedback
 * @copyright  2023 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Stuart Lamour <s.lamour@ucl.ac.uk>
 * @author     Matthias Opitz <m.opitz@ucl.ac.uk>
 */

use Behat\Gherkin\Node\TableNode;

/**
 * Steps definitions.
 *
 * @package    block_my_feedback
 * @copyright  2023 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Stuart Lamour <s.lamour@ucl.ac.uk>
 * @author     Matthias Opitz <m.opitz@ucl.ac.uk>
 */
class behat_block_my_feedback extends behat_base {
    /**
     * Allocates markers to submissions
     *
     * @Given /^I allocate the following markers for assignment "(?P<namesstring>[^"]*)":$/
     * @param string $assignname
     * @param TableNode $table
     * @return void
     */
    public function allocate_assignment_markers(string $assignname, TableNode $table): void {
        global $CFG, $DB;

        $assignid = $DB->get_field('assign', 'id', ['name' => $assignname], MUST_EXIST);
        $cm = get_coursemodule_from_instance('assign', $assignid, 0, false, MUST_EXIST);
        // Moodle 5.2 moved marker allocations into a separate table.
        $modern = $CFG->branch >= 502;
        $allocationtable = $modern ? 'assign_allocated_marker' : 'assign_user_flags';
        $studentfield = $modern ? 'student' : 'userid';
        $markerfield = $modern ? 'marker' : 'allocatedmarker';

        foreach ($table->getHash() as $allocation) {
            $studentid = $DB->get_field('user', 'id', ['username' => $allocation['Student']], MUST_EXIST);
            $allocatedmarker = $DB->get_field('user', 'id', ['username' => $allocation['Marker']], MUST_EXIST);
            $conditions = ['assignment' => $assignid, $studentfield => $studentid];
            if ($record = $DB->get_record($allocationtable, $conditions)) {
                $DB->set_field($allocationtable, $markerfield, $allocatedmarker, ['id' => $record->id]);
            } else {
                $DB->insert_record($allocationtable, (object) ($conditions + [$markerfield => $allocatedmarker]));
            }
        }

        rebuild_course_cache($cm->course, true);
    }
}
