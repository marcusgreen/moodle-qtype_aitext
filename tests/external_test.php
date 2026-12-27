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

namespace qtype_aitext;

use qtype_aitext_external;

/**
 * Tests for the generate_test_responses external function.
 *
 * None of these tests reach an AI backend: they cover the paths that return
 * before a request is made, and the parsing of a canned AI reply.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_aitext_external
 * @runTestsInSeparateProcesses
 */
final class external_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        // The external class includes lib/externallib.php, which needs process isolation.
        require_once($CFG->dirroot . '/question/type/aitext/classes/external.php');
        $this->resetAfterTest();
        set_config('enable_gentestresponses', 1, 'qtype_aitext');
    }

    /**
     * Nothing is generated when the admin setting is off.
     */
    public function test_disabled_setting_is_rejected(): void {
        set_config('enable_gentestresponses', 0, 'qtype_aitext');
        $result = $this->generate();

        $this->assertFalse($result->status);
        $this->assertSame(get_string('gentestresponsesdisabled', 'qtype_aitext'), $result->message);
        $this->assertSame([], $result->responses);
    }

    /**
     * Call generate_test_responses as admin in a course context.
     *
     * @param array $overrides arguments to change from the valid defaults
     * @return \stdClass the external function result
     */
    private function generate(array $overrides = []): \stdClass {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $args = array_merge([
            'questiontext' => '<p>What is the capital of France?</p>',
            'prompt' => 'Check the response names Paris.',
            'marksscheme' => 'Award 1 mark for Paris.',
            'defaultmark' => 1,
            'contextid' => \context_course::instance($course->id)->id,
            'numresponses' => 1,
        ], $overrides);
        return qtype_aitext_external::generate_test_responses(...array_values($args));
    }

    /**
     * Missing question text, prompt or mark is rejected before any AI request.
     *
     * @dataProvider invalid_input_provider
     * @param array $overrides arguments to change from the valid defaults
     */
    public function test_invalid_input_is_rejected(array $overrides): void {
        $result = $this->generate($overrides);

        $this->assertFalse($result->status);
        $this->assertSame(get_string('gentestresponsesinvalid', 'qtype_aitext'), $result->message);
        $this->assertSame([], $result->responses);
    }

    /**
     * Inputs that should be rejected.
     *
     * @return array
     */
    public static function invalid_input_provider(): array {
        return [
            'empty prompt' => [['prompt' => '']],
            'whitespace prompt' => [['prompt' => "  \n"]],
            'zero mark' => [['defaultmark' => 0]],
            'empty question text' => [['questiontext' => '']],
            'empty editor markup' => [['questiontext' => '<p>&nbsp;</p>']],
        ];
    }

    /**
     * A count of one or less gives only the nonsense string, without asking the AI.
     *
     * @dataProvider small_count_provider
     * @param int $numresponses the requested count
     */
    public function test_small_count_returns_only_nonsense_string(int $numresponses): void {
        $result = $this->generate(['numresponses' => $numresponses]);

        $this->assertTrue($result->status);
        $this->assertCount(1, $result->responses);
        $this->assertStringStartsWith('{{expected: 0/', $result->responses[0]);
        $this->assertStringContainsString('Random nonsense string', $result->responses[0]);
        $this->assertSame('', $result->message);
    }

    /**
     * Counts that are clamped to one.
     *
     * @return array
     */
    public static function small_count_provider(): array {
        return [
            'one' => [1],
            'zero' => [0],
            'negative' => [-5],
        ];
    }

    /**
     * The AI reply is split on dashes, cleaned of HTML and blanks, and cut to the limit.
     */
    public function test_parse_test_responses(): void {
        $method = new \ReflectionMethod(qtype_aitext_external::class, 'parse_test_responses');
        $raw = "{{Excellent}}\nParis is the capital.\n-----\n\n-----\n<p>{{Weak}}\nLondon</p>\n  -----  \n{{Extra}}\nMadrid";

        $this->assertSame(
            ["{{Excellent}}\nParis is the capital.", "{{Weak}}\nLondon", "{{Extra}}\nMadrid"],
            $method->invoke(null, $raw, 10)
        );
        $this->assertSame(
            ["{{Excellent}}\nParis is the capital.", "{{Weak}}\nLondon"],
            $method->invoke(null, $raw, 2)
        );
        $this->assertSame([], $method->invoke(null, "-----\n  \n-----", 5));
    }
}
