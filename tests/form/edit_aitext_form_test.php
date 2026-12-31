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

namespace qtype_aitext\form;

defined('MOODLE_INTERNAL') || die();
global $CFG;

require_once($CFG->dirroot . '/question/type/edit_question_form.php');
require_once($CFG->dirroot . '/question/type/aitext/edit_aitext_form.php');

/**
 * Tests for adding generated sample responses to the edit form.
 *
 * The generatetests JS posts the AI responses back through the generatedresponses
 * hidden field, having raised option_repeats so there are enough rows.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_aitext_edit_form
 */
final class edit_aitext_form_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        $_POST = [];
        parent::tearDown();
    }

    /**
     * Build the edit form for a new question as if the given data had been posted, and render it.
     *
     * @param array $post the posted form data
     * @param bool $enabled whether the generate sample responses setting is on
     * @return string the rendered form
     */
    private function render_posted_form(array $post, bool $enabled = true): string {
        return $this->make_form($post, $enabled)->render();
    }

    /**
     * Build the edit form for a new question as if the given data had been posted.
     *
     * @param array $post the posted form data
     * @param bool $enabled whether the generate sample responses setting is on
     * @return \qtype_aitext_edit_form
     */
    private function make_form(array $post, bool $enabled = true): \qtype_aitext_edit_form {
        global $PAGE, $USER;
        $this->resetAfterTest();
        set_config('enable_gentestresponses', (int) $enabled, 'qtype_aitext');
        $this->setAdminUser();
        $PAGE->set_url('/question/bank/editquestion/question.php');

        $course = $this->getDataGenerator()->create_course();
        if (\core_component::get_component_directory('mod_qbank')) {
            $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
            $bankcontext = \context_module::instance($qbank->cmid);
        } else {
            // Moodle 4.5 has no qbank module; question banks live in the course context.
            $bankcontext = \context_course::instance($course->id);
        }
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')
            ->create_question_category(['contextid' => $bankcontext->id]);

        $question = new \stdClass();
        $question->qtype = 'aitext';
        $question->contextid = $bankcontext->id;
        $question->createdby = $USER->id;
        $question->category = $category->id;

        $_POST = array_merge([
            'sesskey' => sesskey(),
            '_qf__qtype_aitext_edit_form' => 1,
        ], $post);

        return new \qtype_aitext_edit_form(
            new \moodle_url('/'),
            $question,
            $category,
            new \core_question\local\bank\question_edit_contexts($bankcontext)
        );
    }

    /**
     * Get the value of each sample response textarea, keyed by row index.
     *
     * @param string $html the rendered form
     * @return string[]
     */
    private function sample_rows(string $html): array {
        preg_match_all('~<textarea[^>]*name="sampleresponses\[(\d+)\]"[^>]*>(.*?)</textarea>~s', $html, $matches);
        $rows = [];
        foreach ($matches[1] as $i => $idx) {
            $rows[(int) $idx] = html_entity_decode(trim($matches[2][$i]), ENT_QUOTES);
        }
        return $rows;
    }

    /**
     * Sample responses are numbered in sequence, skipping deleted rows.
     *
     * @dataProvider numbering_provider
     * @param array $deleted posted delete-hidden values, keyed by row index
     */
    public function test_sample_responses_are_numbered_in_sequence(array $deleted): void {
        $html = $this->render_posted_form([
            'option_repeats' => 4,
            'sampleresponses' => ['A', 'B', 'C', 'D'],
            'delete-hidden' => $deleted,
        ]);

        $count = 4 - count($deleted);
        preg_match_all('~<label[^>]*for="id_sampleresponses_\d+"[^>]*>\s*Sample response (\d+)\s*</label>~', $html, $matches);
        $this->assertSame(array_map('strval', range(1, $count)), $matches[1]);
    }

    /**
     * Deleted rows for the numbering test.
     *
     * @return array
     */
    public static function numbering_provider(): array {
        return [
            'none deleted' => [[]],
            'middle deleted' => [[1 => 1]],
            'first and last deleted' => [[0 => 1, 3 => 1]],
        ];
    }

    /**
     * With the setting off there is no button and posted responses are ignored.
     */
    public function test_disabled_setting_hides_button_and_ignores_responses(): void {
        $html = $this->render_posted_form([
            'option_repeats' => 2,
            'sampleresponses' => ['', ''],
            'generatedresponses' => json_encode(['First']),
        ], false);

        $this->assertStringNotContainsString('id_gentestresponsesbtn', $html);
        $this->assertSame([0 => '', 1 => ''], $this->sample_rows($html));
    }

    /**
     * Empty rows are filled in order and existing responses are left alone.
     */
    public function test_generated_responses_fill_empty_rows(): void {
        $html = $this->render_posted_form([
            'option_repeats' => 4,
            'sampleresponses' => ['Kept', '', ''],
            'generatedresponses' => json_encode(['First', 'Second', 'Third']),
        ]);

        $this->assertSame([0 => 'Kept', 1 => 'First', 2 => 'Second', 3 => 'Third'], $this->sample_rows($html));
        $this->assertStringContainsString(get_string('gentestresponseswritten', 'qtype_aitext', 3), $html);
    }

    /**
     * Deleted rows are skipped, so responses can be added after every row is deleted.
     */
    public function test_generated_responses_skip_deleted_rows(): void {
        $html = $this->render_posted_form([
            'option_repeats' => 3,
            'delete-hidden' => [0 => 1],
            'generatedresponses' => json_encode(['First', 'Second']),
        ]);

        $this->assertSame([1 => 'First', 2 => 'Second'], $this->sample_rows($html));
    }

    /**
     * The nonsense string, always the first generated response, gets an expected mark of 0.
     */
    public function test_generated_nonsense_row_expects_zero(): void {
        $html = $this->render_posted_form([
            'option_repeats' => 3,
            'sampleresponses' => ['Kept', '', ''],
            'expectedmarks' => ['3', '', ''],
            'generatedresponses' => json_encode(["{{expected: 0/5. Nonsense}}\nxq7", "{{expected: 4/5. Good}}\nAnswer"]),
        ]);

        $this->assertSame([0 => '3', 1 => '0', 2 => ''], $this->expected_marks($html));
    }

    /**
     * The mark in an {{expected: ...}} annotation is shown below the field with a Use button, not filled in.
     */
    public function test_annotated_mark_is_suggested(): void {
        $html = $this->render_posted_form([
            'option_repeats' => 2,
            'sampleresponses' => ["{{expected: 4/5. Good answer}}\nFrogs", 'Plain'],
        ]);

        $suggested = get_string('expectedmarksuggested', 'qtype_aitext', '4');
        $this->assertStringContainsString(
            '<span class="form-text text-muted" id="id_expectedmarksuggestion_0">' . $suggested . '</span>',
            $html
        );
        $this->assertMatchesRegularExpression('~data-aitext-usemark="0" data-mark="4"~', $html);
        $this->assertMatchesRegularExpression(
            '~name="expectedmarks\[0\]"[^>]*aria-describedby="id_expectedmarksuggestion_0"~',
            $html
        );
        $this->assertDoesNotMatchRegularExpression('~name="expectedmarks\[\d\]"[^>]*placeholder=~', $html);
        $this->assertStringNotContainsString('id="id_expectedmarksuggestion_1"', $html);
        $this->assertStringNotContainsString('data-aitext-usemark="1"', $html);
        $this->assertSame([0 => '', 1 => ''], $this->expected_marks($html));
    }

    /**
     * Marks are read only from an {{expected: N...}} annotation at the start of a response.
     *
     * @dataProvider suggested_mark_provider
     * @param string $response the sample response
     * @param string|null $mark the expected suggestion
     */
    public function test_get_suggested_mark(string $response, ?string $mark): void {
        $this->assertSame($mark, \qtype_aitext_edit_form::get_suggested_mark($response));
    }

    /**
     * Responses and the suggestion read from each.
     *
     * @return array
     */
    public static function suggested_mark_provider(): array {
        return [
            'whole' => ["{{expected: 4/5. Good}}\nText", '4'],
            'decimal' => ['{{ Expected : 2.5/5 }} Text', '2.5'],
            'no maximum' => ['{{expected: 3}}', '3'],
            'leading space' => ["  \n{{expected: 1/5}}", '1'],
            'other annotation' => ['{{Excellent answer, expected full marks}}', null],
            'not at start' => ['Text {{expected: 4/5}}', null],
            'plain' => ['Text', null],
        ];
    }

    /**
     * Expected marks must be numbers from 0 to the default mark, unless the response is empty.
     */
    public function test_expected_mark_validation(): void {
        $form = $this->make_form([]);
        $errors = $form->validation([
            'category' => '0,0',
            'defaultmark' => 5,
            'sampleresponses' => ['a', 'b', 'c', 'd', '', 'f'],
            'expectedmarks' => ['5', '0', '-1', '5.5', 'abc', 'abc'],
        ], []);

        $this->assertArrayNotHasKey('expectedmarks[0]', $errors);
        $this->assertArrayNotHasKey('expectedmarks[1]', $errors);
        $this->assertArrayHasKey('expectedmarks[2]', $errors);
        $this->assertArrayHasKey('expectedmarks[3]', $errors);
        $this->assertArrayNotHasKey('expectedmarks[4]', $errors);
        $this->assertArrayHasKey('expectedmarks[5]', $errors);
    }

    /**
     * Get the value of each expected mark field, keyed by row index.
     *
     * @param string $html the rendered form
     * @return string[]
     */
    private function expected_marks(string $html): array {
        preg_match_all('~<input[^>]*name="expectedmarks\[(\d+)\]"[^>]*>~', $html, $matches);
        $marks = [];
        foreach ($matches[1] as $i => $idx) {
            preg_match('~value="([^"]*)"~', $matches[0][$i], $value);
            $marks[(int) $idx] = $value[1] ?? '';
        }
        return $marks;
    }

    /**
     * The hidden field is cleared so the responses are only added once.
     */
    public function test_generated_responses_field_is_cleared(): void {
        $html = $this->render_posted_form([
            'option_repeats' => 1,
            'generatedresponses' => json_encode(['First']),
        ]);

        $this->assertMatchesRegularExpression('~name="generatedresponses"\s+type="hidden"\s+value=""~', $html);
    }

    /**
     * Invalid or missing data leaves the rows as they were, with no status message.
     *
     * @dataProvider ignored_data_provider
     * @param string|null $generated the posted generatedresponses value, null for none
     */
    public function test_invalid_generated_responses_are_ignored(?string $generated): void {
        $post = ['option_repeats' => 1, 'sampleresponses' => ['']];
        if ($generated !== null) {
            $post['generatedresponses'] = $generated;
        }
        $html = $this->render_posted_form($post);

        $this->assertSame([0 => ''], $this->sample_rows($html));
        $this->assertStringNotContainsString(get_string('gentestresponseswritten', 'qtype_aitext', 1), $html);
    }

    /**
     * Posted values that must not add any rows.
     *
     * @return array
     */
    public static function ignored_data_provider(): array {
        return [
            'not posted' => [null],
            'empty' => [''],
            'not json' => ['not json'],
            'json object' => ['{"a": 1}'],
            'no strings' => ['[1, 2]'],
        ];
    }
}
