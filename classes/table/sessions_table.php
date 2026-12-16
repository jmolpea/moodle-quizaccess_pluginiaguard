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
 * Table with the protected sessions of a quiz.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_pluginiaguard\table;

use quizaccess_pluginiaguard\local\access;
use quizaccess_pluginiaguard\local\config;
use quizaccess_pluginiaguard\local\reviewer;
use quizaccess_pluginiaguard\local\session_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/tablelib.php');

/**
 * Table with the protected sessions of a quiz, for the screen and for downloading.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sessions_table extends \table_sql {
    /** @var string[] Name of the string of each state. */
    public const STATE_STRINGS = [
        session_manager::SETUP => 'state_setup',
        session_manager::READY => 'state_ready',
        session_manager::ACTIVE => 'state_active',
        session_manager::ENDED => 'state_ended',
        session_manager::ABANDONED => 'state_abandoned',
        session_manager::LOCKED => 'state_locked',
    ];

    /** @var string[] Style of each opinion of the AI service. */
    public const VERDICT_CLASSES = [
        'clean' => 'pguard-high',
        'review' => 'pguard-moderate',
        'serious' => 'pguard-low',
        'inconclusive' => 'pguard-info',
    ];

    /** @var \context_module Context of the quiz. */
    protected $context;

    /** @var \stdClass|\cm_info Course module of the quiz. */
    protected $cm;

    /** @var string Id of the form that sends the chosen sessions to the review with AI. */
    public const REVIEW_FORM = 'pguard-review-form';

    /** @var bool Whether the quiz uses the review with AI, so that its opinion is shown. */
    protected $showreview = false;

    /** @var bool Whether the user can choose sessions for the review with AI. */
    protected $canreview = false;

    /**
     * Constructor.
     *
     * @param string $uniqueid Id of the table
     * @param \stdClass|\cm_info $cm Course module of the quiz
     * @param \context_module $context Context of the quiz
     * @param \moodle_url $baseurl Address of the page that shows the table
     */
    public function __construct(string $uniqueid, $cm, \context_module $context, \moodle_url $baseurl) {
        parent::__construct($uniqueid);
        $this->cm = $cm;
        $this->context = $context;
        $this->useridfield = 'userid';
        $this->define_baseurl($baseurl);
        $options = config::options_for_quiz((int) $cm->instance);
        $this->showreview = $options['aireview'] !== config::AI_OFF;
        $this->canreview = $this->showreview && has_capability('quizaccess/pluginiaguard:aireview', $context);
    }

    /**
     * Whether the table lets the user choose sessions for the review with AI.
     *
     * @return bool
     */
    public function can_review(): bool {
        return $this->canreview && !$this->is_downloading();
    }

    /**
     * Defines columns and query. Call it after is_downloading().
     *
     * @return void
     */
    public function setup_report(): void {
        global $DB;
        $component = config::COMPONENT;

        $columns = [];
        if ($this->can_review()) {
            $columns['select'] = \html_writer::checkbox('', 1, false, '', [
                'data-action' => 'pguard-select-all',
                'aria-label' => get_string('selectall'),
            ]);
        }
        $columns += [
            'fullname' => get_string('fullnameuser'),
            'timecreated' => get_string('col_started', $component),
            'duration' => get_string('col_duration', $component),
            'state' => get_string('col_state', $component),
            'violations' => get_string('col_violations', $component),
            'score' => get_string('col_score', $component),
            'confidence' => get_string('col_confidence', $component),
            'bot' => get_string('col_bot', $component),
        ];
        if ($this->showreview) {
            $columns['aiverdict'] = get_string('col_ai', $component);
        }
        if (!$this->is_downloading()) {
            $columns['actions'] = get_string('actions');
        }
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->sortable(true, 'timecreated', SORT_DESC);
        $this->no_sorting('duration');
        $this->no_sorting('actions');
        $this->no_sorting('select');
        $this->no_sorting('aiverdict');
        $this->collapsible(false);

        [$usersql, $params] = access::visible_users_sql($this->cm, $this->context, 's.userid');
        $params['quizid'] = $this->cm->instance;
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $fields = "s.id, s.userid, s.attemptid, s.state, s.timecreated, s.timestarted, s.timelastbeat, s.timeended,
                   s.violations, s.score, s.confidence, s.bot, s.preview, $namefields,
                   r.status AS aistatus, r.verdict AS aiverdict, r.confidence AS aiconfidence";
        $from = '{' . config::TABLE_SESSIONS . '} s JOIN {user} u ON u.id = s.userid';
        $where = "s.quizid = :quizid $usersql";
        $join = ' LEFT JOIN {' . config::TABLE_REVIEWS . '} r ON r.sessionid = s.id';
        $this->set_sql($fields, $from . $join, $where, $params);
        $this->set_count_sql("SELECT COUNT(1) FROM $from WHERE $where", $params);
    }

    /**
     * When the session started.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_timecreated($row): string {
        return userdate($row->timecreated, get_string('strftimedatetimeshort', 'langconfig'));
    }

    /**
     * How long the session lasted.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_duration($row): string {
        $end = $row->timeended ?: $row->timelastbeat;
        $seconds = max(0, (int) $end - (int) ($row->timestarted ?: $row->timecreated));
        return $seconds > 0 ? format_time($seconds) : '-';
    }

    /**
     * State of the session.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_state($row): string {
        $text = get_string(self::STATE_STRINGS[(int) $row->state] ?? 'state_ended', config::COMPONENT);
        if ($row->preview) {
            $text .= ' (' . get_string('preview', 'quiz') . ')';
        }
        if ($this->is_downloading()) {
            return $text;
        }
        $class = (int) $row->state === session_manager::LOCKED ? 'pguard-badge pguard-low' : 'pguard-badge';
        return \html_writer::span($text, $class);
    }

    /**
     * Score of the session.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_score($row): string {
        return $row->score === null ? '-' : (string) (int) $row->score;
    }

    /**
     * Confidence level of the session.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_confidence($row): string {
        if (!in_array($row->confidence, ['high', 'moderate', 'low'], true)) {
            return '-';
        }
        $text = get_string('confidence_' . $row->confidence, config::COMPONENT);
        return $this->is_downloading() ? $text : \html_writer::span($text, 'pguard-badge pguard-' . $row->confidence);
    }

    /**
     * Verdict on automation of the session.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_bot($row): string {
        if (!in_array($row->bot, ['none', 'suspected', 'likely'], true)) {
            return '-';
        }
        $classes = ['none' => 'pguard-high', 'suspected' => 'pguard-moderate', 'likely' => 'pguard-low'];
        $text = get_string('bot_' . $row->bot, config::COMPONENT);
        return $this->is_downloading() ? $text : \html_writer::span($text, 'pguard-badge ' . $classes[$row->bot]);
    }

    /**
     * Box to choose the session for the review with AI. It belongs to a form outside the table.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_select($row): string {
        if (!in_array((int) $row->state, reviewer::REVIEWABLE, true)) {
            return '';
        }
        return \html_writer::checkbox('sessionids[]', $row->id, false, '', [
            'form' => self::REVIEW_FORM,
            'data-action' => 'pguard-select',
            'aria-label' => get_string('selectitem', 'moodle', fullname($row)),
        ]);
    }

    /**
     * Opinion of the AI service on the session.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_aiverdict($row): string {
        if ($row->aistatus === null) {
            return '-';
        }
        $status = (int) $row->aistatus;
        if ($status !== reviewer::DONE) {
            return get_string($status === reviewer::PENDING ? 'ai_pending' : 'ai_failed', config::COMPONENT);
        }
        if (!isset(self::VERDICT_CLASSES[$row->aiverdict])) {
            return '-';
        }
        $text = get_string('ai_' . $row->aiverdict, config::COMPONENT);
        if ($this->is_downloading()) {
            return $text . ' (' . (int) $row->aiconfidence . ' %)';
        }
        return \html_writer::span($text, 'pguard-badge ' . self::VERDICT_CLASSES[$row->aiverdict]);
    }

    /**
     * Links to see, unlock and delete the session.
     *
     * @param \stdClass $row Row of the table
     * @return string
     */
    public function col_actions($row): string {
        $base = '/mod/quiz/accessrule/pluginiaguard/';
        $links = [
            \html_writer::link(
                new \moodle_url($base . 'session.php', ['id' => $row->id]),
                get_string('viewevidence', config::COMPONENT)
            ),
        ];
        $locked = (int) $row->state === session_manager::LOCKED;
        if ($locked && has_capability('quizaccess/pluginiaguard:managesessions', $this->context)) {
            $links[] = \html_writer::link(
                new \moodle_url($base . 'action.php', ['id' => $row->id, 'action' => 'unlock']),
                get_string('unlock', config::COMPONENT)
            );
        }
        if (has_capability('quizaccess/pluginiaguard:deleteevidence', $this->context)) {
            $links[] = \html_writer::link(
                new \moodle_url($base . 'action.php', ['id' => $row->id, 'action' => 'delete']),
                get_string('delete')
            );
        }
        return implode(' · ', $links);
    }
}
