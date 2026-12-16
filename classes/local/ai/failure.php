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

namespace quizaccess_pluginiaguard\local\ai;

/**
 * A review with AI that could not be completed.
 *
 * The code says what to do next: aierror_temporary (the service is busy or cannot be reached: try later),
 * aierror_config (the service rejects the key, the model or the request: nothing will work until the site
 * changes its settings) or aierror_answer (the service answered, but not with a usable opinion).
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class failure extends \moodle_exception {
    /** @var string The service is busy or cannot be reached. */
    public const TEMPORARY = 'aierror_temporary';

    /** @var string The service rejects the key, the model or the request. */
    public const CONFIG = 'aierror_config';

    /** @var string The service answered without a usable opinion. */
    public const ANSWER = 'aierror_answer';

    /** @var string Short detail given by the service, already cleaned. */
    public $detail;

    /**
     * Constructor.
     *
     * @param string $code One of the constants of this class
     * @param string $detail Short detail given by the service; never the key
     */
    public function __construct(string $code, string $detail = '') {
        $this->detail = \core_text::substr(clean_param($detail, PARAM_TEXT), 0, 200);
        parent::__construct($code, 'quizaccess_pluginiaguard', '', $this->detail);
    }
}
