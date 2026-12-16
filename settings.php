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
 * Site settings of Pluginia Exam Guard.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use quizaccess_pluginiaguard\admin\setting_bounded_int;
use quizaccess_pluginiaguard\local\config;

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $component = 'quizaccess_pluginiaguard';

    $intro = get_string('settings_intro', $component);
    $manual = \quizaccess_pluginiaguard\manual::notice();
    if ($manual !== '') {
        $intro .= html_writer::empty_tag('br') . $manual;
    }
    $settings->add(new admin_setting_heading($component . '/intro', '', $intro));

    // Each number is saved only inside its limits, which are also those that the plugin applies.
    $addnumber = static function (string $name) use ($settings, $component): void {
        [$default, $min, $max] = config::NUMBERS[$name];
        $settings->add(new setting_bounded_int(
            $component . '/' . $name,
            get_string('settings_' . $name, $component),
            get_string('settings_' . $name . '_desc', $component),
            $default,
            $min,
            $max
        ));
    };

    $addnumber('heartbeatgrace');
    $addnumber('camerainterval');
    $addnumber('screeninterval');
    $addnumber('maxshots');
    $addnumber('retentiondays');
    $addnumber('pictureretentiondays');

    $settings->add(new admin_setting_heading(
        $component . '/faceheading',
        get_string('settings_faceheading', $component),
        get_string('settings_faceheading_desc', $component)
    ));
    $settings->add(new admin_setting_configcheckbox(
        $component . '/allowfacematch',
        get_string('settings_allowfacematch', $component),
        get_string('settings_allowfacematch_desc', $component),
        0
    ));
    $addnumber('matchthreshold');
}
