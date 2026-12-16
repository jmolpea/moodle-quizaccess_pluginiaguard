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

namespace quizaccess_pluginiaguard\admin;

/**
 * A site setting that accepts only a whole number between two limits.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setting_bounded_int extends \admin_setting_configtext {
    /** @var int Smallest value accepted. */
    protected $min;

    /** @var int Largest value accepted. */
    protected $max;

    /**
     * Constructor.
     *
     * @param string $name Full name of the setting, for example quizaccess_pluginiaguard/maxshots
     * @param string $visiblename Name shown
     * @param string $description Description shown
     * @param int $default Factory value
     * @param int $min Smallest value accepted
     * @param int $max Largest value accepted
     */
    public function __construct(string $name, string $visiblename, string $description, int $default, int $min, int $max) {
        $this->min = $min;
        $this->max = $max;
        parent::__construct($name, $visiblename, $description, $default, PARAM_INT, 6);
    }

    /**
     * Checks that the value is a whole number inside the limits.
     *
     * @param string $data Value typed
     * @return true|string True when it is valid, or the error to show
     */
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid === true && ((int) $data < $this->min || (int) $data > $this->max)) {
            $valid = false;
        }
        if ($valid !== true) {
            return get_string('errorrange', 'quizaccess_pluginiaguard', ['min' => $this->min, 'max' => $this->max]);
        }
        return true;
    }
}
