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
 * Link to the online configuration manual.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard;

/**
 * The configuration manual: its address and the link shown in the settings pages.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class manual {
    /** @var string Address of the online configuration manual. Change it here only. */
    public const URL = 'https://claude.ai/artifact/Mov34EiZsihohVW6RaRELf';

    /**
     * Link to the manual, opening in a new tab; empty while the manual has no address.
     *
     * @return string HTML
     */
    public static function link(): string {
        if (self::URL === '') {
            return '';
        }
        return \html_writer::link(
            self::URL,
            get_string('manuallink', 'quizaccess_pluginiaguard'),
            ['target' => '_blank', 'rel' => 'noopener noreferrer']
        );
    }

    /**
     * Sentence introducing the manual, with the link in it; empty while the manual has no address.
     *
     * @return string HTML
     */
    public static function notice(): string {
        $link = self::link();
        return $link === '' ? '' : get_string('manuallink_desc', 'quizaccess_pluginiaguard', $link);
    }
}
