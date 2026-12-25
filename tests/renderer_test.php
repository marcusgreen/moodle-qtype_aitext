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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/aitext/tests/helper.php');

/**
 * Unit tests for the aitext renderer.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_aitext_renderer
 */
final class renderer_test extends \qbehaviour_walkthrough_test_base {
    /**
     * Render the feedback area of an attempt at an aitext question with an exemplar response.
     *
     * The behaviour only shows the right answer once the attempt is finished, and finishing
     * grades the response with the AI, so the qtype renderer is called directly.
     *
     * @param string $exemplar the exemplar response.
     * @param int $rightanswer whether the display options show the right answer.
     * @return string the rendered feedback.
     */
    private function render_feedback(string $exemplar, int $rightanswer): string {
        global $PAGE;
        $question = \test_question_maker::make_question('aitext', 'editor');
        $question->spellcheck = false;
        $question->exemplar = $exemplar;
        $this->start_attempt_at_question($question, 'deferredfeedback', 1);

        $options = new \question_display_options();
        $options->rightanswer = $rightanswer;
        $qa = $this->quba->get_question_attempt($this->slot);
        return $PAGE->get_renderer('qtype_aitext')->feedback($qa, $options);
    }

    /**
     * The exemplar is shown, escaped, as the right answer when the display options allow it.
     */
    public function test_exemplar_shown_as_right_answer(): void {
        $this->resetAfterTest();
        set_config('enable_exemplar', 1, 'qtype_aitext');
        $output = $this->render_feedback('Frogs <b>are</b> amphibians.', \question_display_options::VISIBLE);

        $this->assertStringContainsString('class="rightanswer"', $output);
        $this->assertStringContainsString(get_string('exemplarrightanswer', 'qtype_aitext'), $output);
        $this->assertStringContainsString('Frogs &lt;b&gt;are&lt;/b&gt; amphibians.', $output);
    }

    /**
     * The exemplar is not shown when the display options hide the right answer.
     */
    public function test_exemplar_hidden_without_right_answer_option(): void {
        $this->resetAfterTest();
        set_config('enable_exemplar', 1, 'qtype_aitext');
        $output = $this->render_feedback('Frogs are amphibians.', \question_display_options::HIDDEN);

        $this->assertStringNotContainsString('Frogs are amphibians.', $output);
    }

    /**
     * The exemplar is not shown when the exemplar setting is off.
     */
    public function test_exemplar_hidden_when_disabled(): void {
        $this->resetAfterTest();
        set_config('enable_exemplar', 0, 'qtype_aitext');
        $output = $this->render_feedback('Frogs are amphibians.', \question_display_options::VISIBLE);

        $this->assertStringNotContainsString('Frogs are amphibians.', $output);
    }
}
