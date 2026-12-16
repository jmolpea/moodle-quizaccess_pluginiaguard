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

use quizaccess_pluginiaguard\local\config;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/adminlib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(setting_bounded_int::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(config::class)]
/**
 * The whole number settings of the site stay inside their limits.
 *
 * @package    quizaccess_pluginiaguard
 * @copyright  2026 RSMAX Consulting S.L.
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \quizaccess_pluginiaguard\admin\setting_bounded_int
 * @covers     \quizaccess_pluginiaguard\local\config
 */
final class setting_bounded_int_test extends \advanced_testcase {
    /**
     * Values typed in a setting that accepts from 10 to 1000.
     *
     * @return array[]
     */
    public static function values(): array {
        return [
            'factory value' => ['150', true],
            'smallest' => ['10', true],
            'largest' => ['1000', true],
            'too small' => ['9', false],
            'too large' => ['1001', false],
            'negative' => ['-20', false],
            'not a number' => ['many', false],
            'decimal' => ['12.5', false],
            'empty' => ['', false],
        ];
    }

    /**
     * Only whole numbers inside the limits are accepted.
     *
     * @dataProvider values
     * @param string $value What the administrator typed
     * @param bool $valid Whether it is accepted
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('values')]
    public function test_validate(string $value, bool $valid): void {
        $setting = new setting_bounded_int('quizaccess_pluginiaguard/maxshots', 'Name', 'Description', 150, 10, 1000);
        $result = $setting->validate($value);
        if ($valid) {
            $this->assertTrue($result);
        } else {
            $this->assertSame('Enter a whole number between 10 and 1000.', $result);
        }
    }

    /**
     * A value outside the limits is not saved.
     */
    public function test_write_setting(): void {
        $this->resetAfterTest();
        $setting = new setting_bounded_int('quizaccess_pluginiaguard/maxshots', 'Name', 'Description', 150, 10, 1000);

        $this->assertSame('', $setting->write_setting('200'));
        $this->assertSame(200, config::max_shots());

        $this->assertNotSame('', $setting->write_setting('5000'));
        $this->assertSame(200, config::max_shots());
    }

    /**
     * Every number of the settings page has a factory value inside its own limits.
     */
    public function test_factory_values_are_inside_the_limits(): void {
        foreach (config::NUMBERS as $name => [$default, $min, $max]) {
            $this->assertGreaterThanOrEqual($min, $default, $name);
            $this->assertLessThanOrEqual($max, $default, $name);
            $this->assertSame($default, config::bounded($name), $name);
        }
    }

    /**
     * A value that reached the database outside the limits (for example from the command line) is brought inside.
     */
    public function test_stored_values_are_kept_inside_the_limits(): void {
        $this->resetAfterTest();

        set_config('maxshots', 5, config::COMPONENT);
        $this->assertSame(10, config::max_shots());
        set_config('maxshots', 99999, config::COMPONENT);
        $this->assertSame(1000, config::max_shots());
        set_config('maxshots', 'many', config::COMPONENT);
        $this->assertSame(150, config::max_shots());
        set_config('heartbeatgrace', 1, config::COMPONENT);
        $this->assertSame(45, config::heartbeat_grace());
    }
}
