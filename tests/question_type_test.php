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

use PHPUnit\Framework\ExpectationFailedException;
use qtype_aitext;
use SebastianBergmann\RecursionContext\InvalidArgumentException;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/aitext/questiontype.php');


/**
 * Unit tests for the aitext question type class.
 *
 * @package    qtype_aitext
 * @copyright  Marcus Green 2025
 * @author     Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class question_type_test extends \advanced_testcase {
    /**
     * Always aitext
     *
     * @var mixed
     */
    protected $qtype;

    protected function setUp(): void {
        parent::setUp();
        $this->qtype = new qtype_aitext();
    }

    protected function tearDown(): void {
        $this->qtype = null;
        parent::tearDown();
    }

    /**
     * Get data skeleton
     * @todo consolidate into another earlier function
     *
     * @return \stdClass
     */
    protected function get_test_question_data() {
        $q = new \stdClass();
        $q->id = 1;
        return $q;
    }
    /**
     * Expanded version of name
     * @todo confirm and perhaps put more detail into this comment
     *
     * @covers ::name()
     *
     * @return void
     * @throws InvalidArgumentException
     * @throws ExpectationFailedException
     */
    public function test_name(): void {
        $this->assertEquals($this->qtype->name(), 'aitext');
    }
    /**
     * Does can_analyse_response work (it will always be false for this qtype)
     *
     * @covers ::can_analyse_responses()
     *
     * @return void
     */
    public function test_can_analyse_responses(): void {
        $this->assertFalse($this->qtype->can_analyse_responses());
    }

    /**
     * An estimate of the score a student would get by guessing randomly.
     * Which unlike a multi choice or similar would be zero or very close to.
     * Used by statistics calculation rather than the actual qtype.
     *
     * @covers ::get_radom_guess_score()
     *
     * @return void
     */
    public function test_get_random_guess_score(): void {
        $q = $this->get_test_question_data();
        $this->assertEquals(0, $this->qtype->get_random_guess_score($q));
    }

    /**
     * Test get_possible_responses
     *
     * @return void
     * @covers ::get_possible_responses()
     */
    public function test_get_possible_responses(): void {
        $q = $this->get_test_question_data();
        $this->assertEquals([], $this->qtype->get_possible_responses($q));
    }

    /**
     * Deleting a question must also delete its sample responses so no orphan
     * rows are left behind in qtype_aitext_sampleresponses.
     *
     * @covers ::delete_question()
     *
     * @return void
     */
    public function test_delete_question_removes_sampleresponses(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        // The 'editor' fixture ships one sample response ('response1').
        $question = $generator->create_question('aitext', 'editor', ['category' => $category->id]);

        // Sanity check: the options row and one sample response row exist.
        $this->assertTrue($DB->record_exists('qtype_aitext', ['questionid' => $question->id]));
        $this->assertEquals(
            1,
            $DB->count_records('qtype_aitext_sampleresponses', ['question' => $question->id])
        );

        $this->qtype->delete_question($question->id, $category->contextid);

        // Both the options row and the sample response rows must be gone.
        $this->assertFalse($DB->record_exists('qtype_aitext', ['questionid' => $question->id]));
        $this->assertEquals(
            0,
            $DB->count_records('qtype_aitext_sampleresponses', ['question' => $question->id])
        );
    }

    /**
     * Re-saving the same question must not accumulate duplicate sample response
     * rows. The stored set must match the submitted form, and blank entries are
     * skipped.
     *
     * @covers ::save_question_options()
     *
     * @return void
     */
    public function test_save_question_options_no_duplicate_sampleresponses(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/question/type/aitext/tests/helper.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        // The 'editor' fixture ships one sample response ('response1').
        $question = $generator->create_question('aitext', 'editor', ['category' => $category->id]);

        $this->assertEquals(
            1,
            $DB->count_records('qtype_aitext_sampleresponses', ['question' => $question->id])
        );

        // Build form data for a re-save of the same question record. Two real
        // sample responses plus a blank one that must be skipped.
        $helper = new \qtype_aitext_test_helper();
        $formdata = $helper->get_aitext_question_form_data_editor();
        $formdata->id = $question->id;
        $formdata->context = \context::instance_by_id($category->contextid);
        $formdata->sampleresponses = ['first response', 'second response', '   '];

        $this->qtype->save_question_options($formdata);

        // Exactly two rows: no duplication of the original, blank entry skipped.
        $this->assertEquals(
            2,
            $DB->count_records('qtype_aitext_sampleresponses', ['question' => $question->id])
        );

        // Saving again with the same data keeps the count stable.
        $this->qtype->save_question_options($formdata);
        $this->assertEquals(
            2,
            $DB->count_records('qtype_aitext_sampleresponses', ['question' => $question->id])
        );
    }

    /**
     * Expected marks are saved with their sample responses, and empty or invalid ones are stored as null.
     *
     * @covers ::save_question_options()
     * @covers ::get_question_options()
     */
    public function test_save_question_options_stores_expected_marks(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/question/type/aitext/tests/helper.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('aitext', 'editor', ['category' => $category->id]);

        $formdata = (new \qtype_aitext_test_helper())->get_aitext_question_form_data_editor();
        $formdata->id = $question->id;
        $formdata->context = \context::instance_by_id($category->contextid);
        // Keys follow the form's repeat indexes; the blank response at 1 is skipped with its mark.
        $formdata->sampleresponses = [0 => 'first', 1 => ' ', 2 => 'third', 3 => 'fourth'];
        $formdata->expectedmarks = [0 => '2.5', 1 => '1', 2 => '', 3 => 'abc'];
        $this->qtype->save_question_options($formdata);

        $marks = $DB->get_records_menu(
            'qtype_aitext_sampleresponses',
            ['question' => $question->id],
            'id ASC',
            'response, expectedmark'
        );
        $this->assertCount(3, $marks);
        $this->assertEqualsWithDelta(2.5, $marks['first'], 0.0001);
        $this->assertNull($marks['third']);
        $this->assertNull($marks['fourth']);
    }

    /**
     * Expected marks survive a Moodle XML export and import.
     *
     * @covers ::export_to_xml
     * @covers ::import_from_xml
     */
    public function test_xml_round_trip_includes_expected_marks(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/xmlize.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('aitext', 'editor', ['category' => $category->id]);
        $DB->set_field('qtype_aitext_sampleresponses', 'expectedmark', 0.5, ['question' => $question->id]);
        $DB->insert_record('qtype_aitext_sampleresponses', ['question' => $question->id, 'response' => 'No mark']);

        $questiondata = \question_bank::load_question_data($question->id);
        $xml = (new \qformat_xml())->writequestion($questiondata);
        $this->assertSame(1, substr_count($xml, '<expectedmark>'));

        $xmldata = class_exists(\core\xml_parser::class) ? (new \core\xml_parser())->parse($xml) : \xmlize($xml);
        $imported = (new \qformat_xml())->try_importing_using_qtypes($xmldata['question'], null, null, 'aitext');
        $this->assertEquals(['response1', 'No mark'], array_values($imported->sampleresponses));
        $this->assertEquals(['0.5', ''], array_values($imported->expectedmarks));
    }

    /**
     * Test the exemplar survives a Moodle XML export and import.
     *
     * @covers ::export_to_xml
     * @covers ::import_from_xml
     */
    public function test_xml_round_trip_includes_exemplar(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/xmlize.php');
        require_once($CFG->dirroot . '/question/format/xml/format.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('aitext', 'plain', ['category' => $category->id]);
        $exemplar = "Frogs are amphibians.\nThey lay eggs in water & ponds.";
        $DB->set_field('qtype_aitext', 'exemplar', $exemplar, ['questionid' => $question->id]);

        $questiondata = \question_bank::load_question_data($question->id);
        $xml = (new \qformat_xml())->writequestion($questiondata);
        $this->assertStringContainsString('<exemplar>', $xml);

        // Moodle 5.1 deprecated xmlize() in favour of \core\xml_parser, which 4.5 does not have.
        $xmldata = class_exists(\core\xml_parser::class) ? (new \core\xml_parser())->parse($xml) : \xmlize($xml);
        $imported = (new \qformat_xml())->try_importing_using_qtypes($xmldata['question'], null, null, 'aitext');
        $this->assertEquals($exemplar, $imported->exemplar);
    }

    /**
     * A question stored with the removed 'noinline' format is loaded as plain text.
     *
     * @covers ::initialise_question_instance
     */
    public function test_noinline_question_loads_as_plain(): void {
        global $DB;
        $this->resetAfterTest();

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('aitext', null, ['category' => $category->id]);
        $DB->set_field('qtype_aitext', 'responseformat', 'noinline', ['questionid' => $question->id]);
        \question_bank::notify_question_edited($question->id);

        $this->assertEquals('plain', \question_bank::load_question($question->id)->responseformat);
    }
}
