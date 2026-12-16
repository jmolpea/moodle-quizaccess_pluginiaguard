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

    // Review with AI: off until the site switches it on, because it sends evidence to an external service.
    $settings->add(new admin_setting_heading(
        $component . '/aiheading',
        get_string('settings_aiheading', $component),
        get_string('settings_aiheading_desc', $component)
    ));
    $settings->add(new admin_setting_configcheckbox(
        $component . '/aienabled',
        get_string('settings_aienabled', $component),
        get_string('settings_aienabled_desc', $component),
        0
    ));
    $settings->add(new admin_setting_configselect(
        $component . '/aiprovider',
        get_string('settings_aiprovider', $component),
        get_string('settings_aiprovider_desc', $component),
        'anthropic',
        [
            'anthropic' => get_string('settings_aiprovider_anthropic', $component),
            'openai' => get_string('settings_aiprovider_openai', $component),
            'gemini' => get_string('settings_aiprovider_gemini', $component),
            'deepseek' => get_string('settings_aiprovider_deepseek', $component),
            'custom' => get_string('settings_aiprovider_custom', $component),
        ]
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        $component . '/aiapikey',
        get_string('settings_aiapikey', $component),
        get_string('settings_aiapikey_desc', $component),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        $component . '/aimodel',
        get_string('settings_aimodel', $component),
        get_string('settings_aimodel_desc', $component, (object) config::AI_MODELS),
        '',
        PARAM_TEXT,
        40
    ));
    $settings->add(new admin_setting_configtext(
        $component . '/aiendpoint',
        get_string('settings_aiendpoint', $component),
        get_string('settings_aiendpoint_desc', $component),
        '',
        PARAM_URL,
        60
    ));
    $addnumber('aiimages');
    $addnumber('aimaxperrun');
}
