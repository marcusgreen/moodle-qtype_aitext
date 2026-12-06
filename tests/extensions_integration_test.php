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

use core\di;
use core\hook\manager;
use PHPUnit\Framework\Attributes\CoversClass;
use qtype_aitext\fixtures\extension_callbacks;
use qtype_aitext\local\extensions;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/edit_question_form.php');
require_once($CFG->dirroot . '/question/type/aitext/edit_aitext_form.php');
require_once(__DIR__ . '/fixtures/extension_callbacks.php');

#[CoversClass(\qtype_aitext_edit_form::class)]
#[CoversClass(\qtype_aitext_renderer::class)]
#[CoversClass(\qtype_aitext::class)]
/**
 * Tests that the edit form, the preview and saving use the extension hooks.
 *
 * The fake extensions are described in tests/fixtures/extension_callbacks.php.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_aitext_edit_form
 * @covers     \qtype_aitext_renderer
 * @covers     \qtype_aitext
 */
final class extensions_integration_test extends \advanced_testcase {
    /** @var \context the question bank context */
    private \context $bankcontext;

    /** @var \stdClass the question category */
    private \stdClass $category;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        extension_callbacks::reset();
        di::set(manager::class, manager::phpunit_get_instance([
            'tool_fixtureone' => __DIR__ . '/fixtures/extension_hooks_one.php',
            'tool_fixturetwo' => __DIR__ . '/fixtures/extension_hooks_two.php',
        ]));
        set_config(extensions::SETTING, 'tool_fixtureone,tool_fixturetwo', 'qtype_aitext');

        $course = $this->getDataGenerator()->create_course();
        if (\core_component::get_component_directory('mod_qbank')) {
            // Moodle 5.x keeps questions in a question bank activity.
            $qbank = $this->getDataGenerator()->create_module('qbank', ['course' => $course->id]);
            $this->bankcontext = \context_module::instance($qbank->cmid);
        } else {
            $this->bankcontext = \context_course::instance($course->id);
        }
        // The generator works on 4.5 too, where question_get_default_category() cannot create one.
        $qgen = $this->getDataGenerator()->get_plugin_generator('core_question');
        $this->category = $qgen->create_question_category(['contextid' => $this->bankcontext->id]);
    }

    /**
     * Create an AIText question.
     *
     * @return \stdClass
     */
    private function create_question(): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        return $generator->create_question('aitext', 'editor', ['category' => $this->category->id]);
    }

    /**
     * Build the edit form for a question.
     *
     * @param \stdClass $question question data, without an id for a new question
     * @return \MoodleQuickForm
     */
    private function get_mform(\stdClass $question): \MoodleQuickForm {
        global $PAGE;
        $PAGE->set_url('/question/bank/editquestion/question.php');
        $question->formoptions = (object) [
            'movecontext' => null,
            'repeatelements' => true,
            'canedit' => true,
            'canmove' => false,
            'cansaveasnew' => true,
        ];
        $question->beingcopied = false;
        $form = new \qtype_aitext_edit_form(
            new \moodle_url('/'),
            $question,
            $this->category,
            new \core_question\local\bank\question_edit_contexts($this->bankcontext)
        );
        return (new \ReflectionProperty($form, '_form'))->getValue($form);
    }

    /**
     * Get the element names of a form, in order.
     *
     * @param \MoodleQuickForm $mform
     * @return string[]
     */
    private function element_names(\MoodleQuickForm $mform): array {
        return array_map(fn($element) => (string) $element->getName(), $mform->_elements);
    }

    public function test_edit_form_shows_extensions_in_their_places(): void {
        $mform = $this->get_mform(\question_bank::load_question_data($this->create_question()->id));
        $names = $this->element_names($mform);

        // Top: the links come straight before the question text.
        $top = array_search('qtype_aitext_extensions_editform_top', $names);
        $this->assertNotFalse($top);
        $this->assertSame('questiontext', $names[$top + 1]);
        $this->assertStringContainsString('Fixture two link', $mform->getElement($names[$top])->toHtml());

        // Response tester: the links and the field come after the sample responses,
        // before the next section.
        $tester = array_search('qtype_aitext_extensions_editform_responsetester', $names);
        $field = array_search('tool_fixtureone_expected', $names);
        $lastsample = max(array_keys(array_filter($names, fn($name) => str_starts_with($name, 'sampleresponses['))));
        $nextheader = array_search('responseoptions', $names);
        $this->assertGreaterThan($lastsample, $tester);
        $this->assertGreaterThan($tester, $field);
        $this->assertLessThan($nextheader, $field);
    }

    /**
     * Get the data for a new question, which has no id yet.
     *
     * @return \stdClass
     */
    private function new_question(): \stdClass {
        return (object) [
            'qtype' => 'aitext',
            'category' => $this->category->id,
            'contextid' => $this->bankcontext->id,
            'createdby' => 2,
        ];
    }

    public function test_edit_form_shows_no_extensions_for_new_question(): void {
        $names = $this->element_names($this->get_mform($this->new_question()));
        $this->assertNotContains('qtype_aitext_extensions_editform_top', $names);
        $this->assertNotContains('qtype_aitext_extensions_editform_responsetester', $names);
        $this->assertNotContains('tool_fixtureone_expected', $names);
    }

    public function test_edit_form_tells_user_to_save_new_question_first(): void {
        $mform = $this->get_mform($this->new_question());
        $names = $this->element_names($mform);

        $note = array_search('qtype_aitext_extensions_savefirst', $names);
        $this->assertNotFalse($note);
        $this->assertSame('questiontext', $names[$note + 1]);
        $this->assertCount(1, array_keys($names, 'qtype_aitext_extensions_savefirst'));
        $this->assertStringContainsString(
            get_string('extensions_savefirst', 'qtype_aitext', 'Fixture one, Fixture two'),
            $mform->getElement('qtype_aitext_extensions_savefirst')->toHtml()
        );
    }

    public function test_save_note_names_only_enabled_extensions(): void {
        set_config(extensions::SETTING, 'tool_fixturetwo,tool_notinstalled', 'qtype_aitext');
        $html = $this->get_mform($this->new_question())->getElement('qtype_aitext_extensions_savefirst')->toHtml();
        $this->assertStringContainsString('Fixture two', $html);
        $this->assertStringNotContainsString('Fixture one', $html);
        $this->assertStringNotContainsString('tool_notinstalled', $html);
    }

    public function test_edit_form_has_no_save_note_when_no_extension_is_enabled(): void {
        set_config(extensions::SETTING, '', 'qtype_aitext');
        $names = $this->element_names($this->get_mform($this->new_question()));
        $this->assertNotContains('qtype_aitext_extensions_savefirst', $names);
    }

    public function test_edit_form_has_no_save_note_for_uninstalled_extension(): void {
        set_config(extensions::SETTING, 'tool_notinstalled', 'qtype_aitext');
        $names = $this->element_names($this->get_mform($this->new_question()));
        $this->assertNotContains('qtype_aitext_extensions_savefirst', $names);
    }

    public function test_edit_form_has_no_save_note_for_saved_question(): void {
        $names = $this->element_names($this->get_mform(\question_bank::load_question_data($this->create_question()->id)));
        $this->assertNotContains('qtype_aitext_extensions_savefirst', $names);
    }

    public function test_saving_question_tells_extensions(): void {
        $question = $this->create_question();
        $this->assertSame([(int) $question->id], extension_callbacks::$saved);
    }

    /**
     * Render a question as the preview would.
     *
     * @param string $pagetype the page type to render on
     * @return string HTML
     */
    private function render_on_page(string $pagetype): string {
        global $PAGE, $USER;
        $question = \question_bank::load_question($this->create_question()->id);
        $quba = \question_engine::make_questions_usage_by_activity(
            'core_question_preview',
            \context_user::instance($USER->id)
        );
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question($question, 1);
        $quba->start_all_questions();

        $PAGE->set_url('/');
        $PAGE->set_context($this->bankcontext);
        $PAGE->set_pagetype($pagetype);
        $options = new \question_display_options();
        $options->context = $this->bankcontext;
        return $quba->render_question($slot, $options);
    }

    public function test_preview_shows_links(): void {
        $html = $this->render_on_page('question-bank-previewquestion-preview');
        $this->assertStringContainsString('qtype_aitext-extensions', $html);
        $this->assertStringContainsString('Fixture one link', $html);
        $this->assertStringContainsString('Fixture two link', $html);
    }

    public function test_quiz_page_shows_no_links(): void {
        $html = $this->render_on_page('mod-quiz-attempt');
        $this->assertStringNotContainsString('qtype_aitext-extensions', $html);
    }
}
