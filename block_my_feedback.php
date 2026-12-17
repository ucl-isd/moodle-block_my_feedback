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

use block_my_feedback\local\marker;
use block_my_feedback\local\student;

/**
 * Block definition class for the block_my_feedback plugin.
 *
 * @package    block_my_feedback
 * @copyright  2023 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Stuart Lamour <s.lamour@ucl.ac.uk>
 * @author     Matthias Opitz <m.opitz@ucl.ac.uk>
 */
class block_my_feedback extends block_base {
    /**
     * Initialises the block.
     *
     * @return void
     */
    public function init() {
        // No title for the block as each section will have one.
        $this->title = '';
    }

    /**
     * Gets the block contents.
     *
     * @return stdClass The block content.
     */
    public function get_content(): stdClass {
        global $OUTPUT, $USER;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->footer = '';

        $marker = new marker();
        $student = new student($this->page);
        $ismarker = $marker->is_marker();
        $isstudent = $student->is_student($USER);

        if (!$ismarker && !$isstudent) {
            return $this->content;
        }

        $courses = enrol_get_all_users_courses($USER->id, true, ['enddate']);
        $template = new stdClass();

        if ($ismarker) {
            $template->markingmods = $marker->fetch_marking($courses);
            if ($template->markingmods) {
                $template->showmarkings = true;
                $template->markingheader = get_string('markingfor', 'block_my_feedback', $USER->firstname);
            }
        }

        if ($isstudent) {
            $template->assessmentmods = $student->fetch_feedback($USER, $courses);
            if ($template->assessmentmods) {
                $template->showassessments = true;
                $template->assessmentheader = get_string('feedbackfor', 'block_my_feedback', $USER->firstname);
            }
        }

        if (!isset($template->markingmods) && !isset($template->assessmentmods)) {
            return $this->content;
        }

        $this->content->text = $OUTPUT->render_from_template('block_my_feedback/content', $template);

        return $this->content;
    }

    /**
     * Defines in which pages this block can be added.
     *
     * @return array of the pages where the block can be added.
     */
    public function applicable_formats() {
        return [
            'admin' => false,
            'site-index' => true,
            'course-view' => false,
            'mod' => false,
            'my' => true,
        ];
    }
}
