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

use stdClass;

/**
 * Shared course visibility and date checks.
 *
 * @package    block_my_feedback
 * @copyright  2023 onwards University College London {@link https://www.ucl.ac.uk/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @author     Stuart Lamour <s.lamour@ucl.ac.uk>
 * @author     Matthias Opitz <m.opitz@ucl.ac.uk>
 */
class course {
    /** Maximum number of items displayed in each list. */
    public const ITEMS_PER_LIST = 5;

    /**
     * Return whether the course is visible and within its date range.
     *
     * @param stdClass $course
     * @return bool
     */
    public static function is_visible_and_current(stdClass $course): bool {
        if (!$course->visible || $course->startdate > time()) {
            return false;
        }

        // Check if the course has ended (with a 3-month grace period).
        if (
            isset($course->enddate) &&
            $course->enddate != 0 &&
            time() > strtotime('+3 month', $course->enddate)
        ) {
            return false;
        }

        // Course is within the valid date range.
        return true;
    }
}
