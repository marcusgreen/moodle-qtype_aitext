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

use coding_exception;
use Exception;
use PHPUnit\Framework\ExpectationFailedException;
use question_attempt_step;
use SebastianBergmann\RecursionContext\InvalidArgumentException;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/aitext/tests/helper.php');
require_once($CFG->dirroot . '/question/type/aitext/questiontype.php');
require_once($CFG->dirroot . '/question/type/aitext/question.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');

use qtype_aitext_test_helper;

/**
 * Unit tests for the aitext question definition class.
 *
 * @package qtype_aitext
 * @copyright 2025 Marcus Green
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \qtype_aitext
 */
final class question_test extends \advanced_testcase {
    /**
     * Instance of the question type class
     * @var question
     */
    public $question;

    /**
     * Create the question type instance used by the tests.
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->question = new \qtype_aitext();
    }

    /**
     * Turn the live LLM flag off so it cannot leak into later tests.
     * @return void
     */
    protected function tearDown(): void {
        if (class_exists('qtype_aitext_question', false)) {
            \qtype_aitext_question::$livetest = false;
        }
        parent::tearDown();
    }

    /**
     * Test the upgrade process that migrates sample answers from the old table structure to the new one.
     *
     * @covers \qtype_aitext\db\upgrade
     * @return void
     */
    public function test_upgrade(): void {
        $this->resetAfterTest(true);
        global $DB;
        $aitext = ['questionid' => 1, 'sampleanswer' => 'sampleanswer'];
        $DB->insert_record('qtype_aitext', $aitext);

        $sampleanswers = $DB->get_records('qtype_aitext', null, '', 'id,sampleanswer');
        foreach ($sampleanswers as $sampleanswer) {
                $record = ['question' => $sampleanswer->id, 'response' => $sampleanswer->sampleanswer];
                $DB->insert_record('qtype_aitext_sampleresponses', $record);
        }
    }

    /**
     * Ensure grader info is persisted when saving question options.
     *
     * @covers ::save_question_options
     */
    public function test_graderinfo_is_saved(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $generator->create_question_category([]);
        $question = $generator->create_question('aitext', 'editor', ['category' => $cat->id]);

        $formdata = \test_question_maker::get_question_form_data('aitext', 'editor');
        $formdata->id = $question->id;
        $formdata->context = \context::instance_by_id($cat->contextid);
        $formdata->graderinfo = [
            'text' => 'Information for graders',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ];

        $qtype = \question_bank::get_qtype('aitext');
        $qtype->save_question_options($formdata);

        $options = $DB->get_record(
            'qtype_aitext',
            ['questionid' => $question->id],
            'graderinfo, graderinfoformat',
            MUST_EXIST
        );
        $this->assertEquals('Information for graders', $options->graderinfo);
        $this->assertEquals(FORMAT_HTML, $options->graderinfoformat);
    }
    /**
     * Make a trivial request to the LLM to check the code works.
     * Skipped unless TEST_LLM_APIKEY is set in config.php or the environment.
     *
     * @covers \qtype_aitext\question::perform_request
     * @return void
     */
    public function test_perform_request(): void {
        qtype_aitext_test_helper::require_live_llm($this);
        $aitext = qtype_aitext_test_helper::make_aitext_question([]);
        $aitext->questiontext = 'What is 2 * 4?';
        $response = $aitext->perform_request('What is 2 * 4 only return a single number');
        $this->assertEquals('8', $response);
    }

    /**
     * Grade a correct and an incorrect answer against the live LLM and check
     * the JSON round trip produces usable marks and feedback.
     * Skipped unless TEST_LLM_APIKEY is set in config.php or the environment.
     *
     * @covers \qtype_aitext_question::grade_response
     * @covers \qtype_aitext_question::perform_request
     * @covers \qtype_aitext_question::process_feedback
     * @return void
     */
    public function test_perform_request_grade_round_trip(): void {
        qtype_aitext_test_helper::require_live_llm($this);
        $aitext = qtype_aitext_test_helper::make_aitext_question([
            'questiontext' => 'What is the capital of France?',
            'aiprompt' => 'Check whether the student names the capital of France.',
            'markscheme' => 'Award 1 mark if the answer is Paris, otherwise 0.',
        ]);

        [$rightfraction, $rightstate] = $aitext->grade_response(['answer' => 'Paris']);
        $this->assertNotEmpty($aitext->lastaicomment);
        $this->assertNotEmpty($aitext->modelused);
        $this->assertEquals(1.0, $rightfraction);
        $this->assertEquals(\question_state::$gradedright, $rightstate);

        [$wrongfraction, $wrongstate] = $aitext->grade_response(['answer' => 'Berlin']);
        $this->assertEquals(0.0, $wrongfraction);
        $this->assertEquals(\question_state::$gradedwrong, $wrongstate);
    }



    /**
     * Tests the call to the quesitonbase summary code
     *
     * @covers ::get_question_summary()
     * @return void
     * @throws coding_exception
     * @throws InvalidArgumentException
     * @throws ExpectationFailedException
     */
    public function test_get_question_summary(): void {
            $this->resetAfterTest(true);
            $aitext = qtype_aitext_test_helper::make_aitext_question([]);
            $aitext->questiontext = 'Hello <img src="http://example.com/globe.png" alt="world" />';
            $this->assertEquals('Hello [world]', $aitext->get_question_summary());
    }

    /**
     * Test the structured prompt template system with various scenarios.
     *
     * This test covers three distinct scenarios:
     * 1. Standard mode - Uses admin template with {{placeholders}}.
     * 2. Expert mode - When aiprompt contains {{response}}, it becomes the template.
     * 3. Language handling - Tests [[language=XX]], [[language=""]], and translatepostfix.
     *
     * @covers \qtype_aitext_question::build_full_ai_prompt
     */
    public function test_build_full_ai_prompt(): void {
        $this->resetAfterTest(true);

        // Setup common test data.
        $question = qtype_aitext_test_helper::make_aitext_question([]);
        $question->questiontext = 'Write a poem about nature';
        $studentresponse = ['answer' => 'The rain in Spain falls mainly on the plain', 'answerformat' => FORMAT_HTML];
        $markscheme = 'One mark for correct grammar';
        $defaultmark = 5;

        // Configure the template system. Note: {{jsonprompt}} and {{defaultmark}} are no longer in the template,
        // they are always appended automatically at the end of the prompt.
        $template = "=== ROLE ===\n{{role}}\n\n=== QUESTION ===\n{{questiontext}}\n\n" .
            "=== GRADING ===\n{{aiprompt}}\n\n=== SCORE ===\n{{markscheme}}\n\n" .
            "=== RESPONSE ===\n{{response}}\n\n=== LANGUAGE ===\n{{language}}";
        set_config('prompttemplate', $template, 'qtype_aitext');
        set_config('roleprompt', 'You are a helpful teacher.', 'qtype_aitext');
        set_config('jsonprompt', 'Return JSON: {"feedback":"...","marks":N}', 'qtype_aitext');

        // Scenario 1: Standard mode with admin template.
        set_config('translatepostfix', true, 'qtype_aitext');
        $aiprompt = 'Check if the poem has good imagery.';
        $result = $question->build_full_ai_prompt($studentresponse, $aiprompt, $defaultmark, $markscheme);

        $this->assertStringContainsString('You are a helpful teacher.', $result);
        $this->assertStringContainsString('Write a poem about nature', $result);
        $this->assertStringContainsString('Check if the poem has good imagery.', $result);
        $this->assertStringContainsString('One mark for correct grammar', $result);
        $this->assertStringContainsString('The rain in Spain', $result);
        $this->assertStringContainsString('Return JSON', $result);
        $this->assertStringContainsString('Maximum score: 5', $result);
        $this->assertStringContainsString('en', $result);

        // Scenario 2: Expert mode via {{response}} placeholder.
        // Note: {{jsonprompt}} and {{defaultmark}} are NOT in the expert prompt, but should still be appended.
        $expertaiprompt = "Du bist ein Deutschlehrer.\n\nFrage: {{questiontext}}\n\n" .
            "Antwort: {{response}}";
        $result = $question->build_full_ai_prompt($studentresponse, $expertaiprompt, $defaultmark, $markscheme);

        $this->assertStringContainsString('Du bist ein Deutschlehrer.', $result);
        $this->assertStringContainsString('Write a poem about nature', $result);
        $this->assertStringContainsString('The rain in Spain', $result);
        $this->assertStringContainsString('Maximum score: 5', $result);
        $this->assertStringContainsString('Return JSON', $result);
        $this->assertStringContainsString('=== OUTPUT FORMAT ===', $result);
        $this->assertStringNotContainsString('You are a helpful teacher.', $result);

        // Scenario 3a: Specific language via [[language=fr]].
        $aiprompt = 'Rate the answer [[language=fr]]';
        $result = $question->build_full_ai_prompt($studentresponse, $aiprompt, $defaultmark, $markscheme);
        $this->assertStringContainsString('fr', $result);
        $this->assertStringNotContainsString('[[language=fr]]', $result);

        // Scenario 3b: Disabled translation via [[language=""]].
        $aiprompt = 'Rate the answer [[language=""]]';
        set_config('translatepostfix', true, 'qtype_aitext');
        $result = $question->build_full_ai_prompt($studentresponse, $aiprompt, $defaultmark, $markscheme);
        $this->assertStringContainsString('the same language as the question', $result);
        $this->assertStringNotContainsString('[[language=""]]', $result);

        // Scenario 3c: translatepostfix disabled.
        set_config('translatepostfix', false, 'qtype_aitext');
        $aiprompt = 'Simple grading instruction';
        $result = $question->build_full_ai_prompt($studentresponse, $aiprompt, $defaultmark, $markscheme);
        $this->assertStringContainsString('the same language as the question', $result);
    }

    /**
     * Test that an empty markscheme is handled correctly with fallback text.
     *
     * @covers \qtype_aitext_question::build_full_ai_prompt
     */
    public function test_build_full_ai_prompt_empty_markscheme(): void {
        $this->resetAfterTest(true);

        $question = qtype_aitext_test_helper::make_aitext_question([]);
        $question->questiontext = 'Test question';

        set_config('prompttemplate', '{{markscheme}}', 'qtype_aitext');
        set_config('translatepostfix', false, 'qtype_aitext');

        $result = $question->build_full_ai_prompt(
            ['answer' => 'Student answer', 'answerformat' => FORMAT_HTML],
            'Grade this',
            10,
            ''
        );

        // Should contain the fallback text for empty markscheme.
        $this->assertStringContainsString('null', $result);
    }

    /**
     * Verify that all kinds of feedback JSONs are parsed properly.
     *
     * @covers ::process_feedback()
     * @dataProvider process_feedback_provider
     * @param string $json The JSON string generated by the LLM.
     * @param bool $exceptionexpected If there is an exception expected during parsing.
     * @param string $expectedfeedback The expected feedback extracted from the JSON.
     * @param bool $expectedmathjaxapplied if it is expected that mathjax filter is being applied
     * @param float|null $expectedmarks The expected marks extracted from the JSON.
     */
    public function test_process_feedback(
        string $json,
        bool $exceptionexpected,
        string $expectedfeedback,
        bool $expectedmathjaxapplied,
        ?float $expectedmarks
    ): void {
        $this->resetAfterTest();
        set_config('disclaimer', '(example disclaimer)', 'qtype_aitext');
        set_config('translatepostfix', false, 'qtype_aitext');

        $questiontext = 'AI question text';
        $aitext = qtype_aitext_test_helper::make_aitext_question(['questiontext' => $questiontext, 'model' => 'llama3']);

        try {
            $processedfeedback = $aitext->process_feedback($json);
        } catch (Exception $e) {
            if ($exceptionexpected) {
                $this->assertTrue(true);
                return;
            } else {
                $this->fail('Unexpected exception thrown: ' . $e->getMessage());
            }
        }
        $this->assertIsObject($processedfeedback);
        // Empty feedback returns the err_nofeedback system message without disclaimer.
        if (empty($json)) {
            $this->assertEquals(
                get_string('err_nofeedback', 'qtype_aitext'),
                $processedfeedback->feedback
            );
        } else {
            // Normal case: feedback is formatted and disclaimer is appended.
            $expectedfeedback = format_text($expectedfeedback, FORMAT_MARKDOWN);
            $this->assertEquals(
                $expectedfeedback . ' (example disclaimer)',
                $processedfeedback->feedback
            );
            if ($expectedmathjaxapplied) {
                $this->assertStringContainsString('<span class="filter_mathjaxloader_equation">', $processedfeedback->feedback);
            }
        }
        $this->assertEquals($expectedmarks, $processedfeedback->marks);
    }

    /**
     * The disclaimer {{model}} (and legacy [[model]]) placeholder is replaced with the
     * model the backend actually used, falling back to the configured model.
     *
     * @covers ::process_feedback()
     * @dataProvider model_placeholder_provider
     * @param string $disclaimer The configured disclaimer text containing a placeholder.
     * @param string|null $modelused The model reported by the backend (null if none).
     * @param string $expecteddisclaimer The disclaimer expected after substitution.
     */
    public function test_process_feedback_model_placeholder(
        string $disclaimer,
        ?string $modelused,
        string $expecteddisclaimer
    ): void {
        $this->resetAfterTest();
        set_config('disclaimer', $disclaimer, 'qtype_aitext');
        set_config('translatepostfix', false, 'qtype_aitext');

        $aitext = qtype_aitext_test_helper::make_aitext_question(['model' => 'llama3']);
        // Simulate what perform_request() records after talking to the backend.
        $aitext->modelused = $modelused;

        $processedfeedback = $aitext->process_feedback('{"feedback": "Good job", "marks": 0}');

        $expectedfeedback = format_text('Good job', FORMAT_MARKDOWN) . ' ' . $expecteddisclaimer;
        $this->assertEquals($expectedfeedback, $processedfeedback->feedback);
    }

    /**
     * Data provider for test_process_feedback_model_placeholder().
     *
     * @return array of test cases
     */
    public static function model_placeholder_provider(): array {
        return [
            'backend model used' => [
                'disclaimer' => '(Response by {{model}})',
                'modelused' => 'gpt-4o',
                'expecteddisclaimer' => '(Response by gpt-4o)',
            ],
            'falls back to configured model when backend reports none' => [
                'disclaimer' => '(Response by {{model}})',
                'modelused' => null,
                'expecteddisclaimer' => '(Response by llama3)',
            ],
            'falls back when backend reports empty string' => [
                'disclaimer' => '(Response by {{model}})',
                'modelused' => '',
                'expecteddisclaimer' => '(Response by llama3)',
            ],
            'legacy double-bracket form still honoured' => [
                'disclaimer' => '(Response by [[model]])',
                'modelused' => 'gpt-4o',
                'expecteddisclaimer' => '(Response by gpt-4o)',
            ],
            'disclaimer without placeholder is unchanged' => [
                'disclaimer' => '(AI generated)',
                'modelused' => 'gpt-4o',
                'expecteddisclaimer' => '(AI generated)',
            ],
        ];
    }

    /**
     * Data provider for test_process_feedback().
     *
     * Provides various generated JSON strings by an external LLM.
     *
     * @return array of test cases
     */
    public static function process_feedback_provider(): array {
        return [
            // If parsing works or not can be seen if the 'expectedfeedback' value is equal to the 'json' value.
            // If that's the case the parsing failed. Otherwise, the feedback and marks could be extracted properly.
            'valid_json' => [
                'json' => '{"feedback": "Good job", "marks": 0}',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Good job',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => 0,
            ],
            'broken_json' => [
                'json' => '{"feedback": "Good job", "marks": 0',
                'exceptionexpected' => false,
                'expectedfeedback' => '{"feedback": "Good job", "marks": 0',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => 0,
            ],
            'valid_json_markdown_formatted' => [
                // phpcs:ignore moodle.Strings.ForbiddenStrings.Found
                'json' => '```json{"feedback": "Good job", "marks": 1}```',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Good job',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => 1,
            ],
            'valid_json_with_text_around' => [
                'json' => 'Here is the feedback: {"feedback": "Well done", "marks": 0.5} Thank you!',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Well done',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => 0.5,
            ],
            'valid_json_with_wrapped_html_tags' => [
                'json' => '<p>{"feedback": "Well done", "marks": 0.5} Thank you!</p>',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Well done',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => 0.5,
            ],
            'valid_json_with_code' => [
                'json' => '{"feedback": "The code has a syntax error: the opening brace '
                    . '\'{\' after the function signature is missing.", "marks": 0.5}',
                'exceptionexpected' => false,
                'expectedfeedback' => 'The code has a syntax error: the opening brace '
                    . '\'{\' after the function signature is missing.',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => 0.5,
            ],
            'not_a_json_at_all' => [
                'json' => 'Not a json string',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Not a json string',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => 0,
            ],
            'empty_json' => [
                'json' => '',
                'exceptionexpected' => false,
                'expectedfeedback' => '',
                'expectedmathjaxapplied' => false,
                'expectedmarks' => null,
            ],
            // The following test cases includes crazy backslash scenarios. The process_feedback function will first "strip" one
            // backslash when parsing the JSON. Then it will substitute each backslash with a double backslash, before sending it
            // through format_text which again will strip one backslash.
            // Overall, the following test cases should represent properly what happens.
            // phpcs:disable moodle.Strings.ForbiddenStrings.Found,moodle.Files.LineLength.TooLong
            'json_with_backslashes' => [
                // This JSON is real answer from an LLM with Markdown code block delimiters.
                'json' => '```json { "feedback": "Die Antwort des Schülers zeigt ein grundlegendes Verständnis für das ' .
                    'Röntgenspektrum und die Entstehung des Bremsspektrums sowie des charakteristischen Spektrums. Es wird ' .
                    'korrekt beschrieben, dass das Bremsspektrum durch das Bremsen der Elektronen entsteht und von der ' .
                    'Beschleunigungsspannung abhängt. Auch die materialabhängige Entstehung des charakteristischen Spektrums ' .
                    'wird erwähnt und teilweise richtig interpretiert. Allerdings fehlen wesentliche physikalische Inhalte: 1. ' .
                    'Es wird nicht erklärt, dass die Bremsstrahlung ein kontinuierliches Spektrum darstellt. ' .
                    '2. Der Unterschied zwischen \(K_\alpha\)- und \(K_\beta\)-Linien des Röntgenspektrums wird nicht ' .
                    'angesprochen. 3. Der Zusammenhang zwischen der Kernladungszahl und den Frequenzen \(K_\alpha\)-Linien ' .
                    '(Moseleys Gesetz) ist ungenau erläutert und könnte präziser beschrieben werden. Insgesamt ist die ' .
                    'Antwort gut, aber es sind noch einige physikalische Details notwendig, um die volle Punktzahl zu ' .
                    'erreichen. Gegeben: 7/10 Punkte.", "marks": 7 } ```',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Die Antwort des Schülers zeigt ein grundlegendes Verständnis für das ' .
                    'Röntgenspektrum und die Entstehung des Bremsspektrums sowie des charakteristischen Spektrums. Es wird ' .
                    'korrekt beschrieben, dass das Bremsspektrum durch das Bremsen der Elektronen entsteht und von der ' .
                    'Beschleunigungsspannung abhängt. Auch die materialabhängige Entstehung des charakteristischen Spektrums ' .
                    'wird erwähnt und teilweise richtig interpretiert. Allerdings fehlen wesentliche physikalische Inhalte: 1. ' .
                    'Es wird nicht erklärt, dass die Bremsstrahlung ein kontinuierliches Spektrum darstellt. ' .
                    '2. Der Unterschied zwischen \\\\(K_\\\\alpha\\\\)- und \\\\(K_\\\\beta\\\\)-Linien des Röntgenspektrums wird nicht ' .
                    'angesprochen. 3. Der Zusammenhang zwischen der Kernladungszahl und den Frequenzen \\\\(K_\\\\alpha\\\\)-Linien ' .
                    '(Moseleys Gesetz) ist ungenau erläutert und könnte präziser beschrieben werden. Insgesamt ist die ' .
                    'Antwort gut, aber es sind noch einige physikalische Details notwendig, um die volle Punktzahl zu ' .
                    'erreichen. Gegeben: 7/10 Punkte.',
                'expectedmathjaxapplied' => true,
                'expectedmarks' => 7,
            ],
            [
                'json' => '{"feedback":"Leider nicht richtig. Erwartet war eine Subtraktionsaufgabe der Form ___ - ___. ' .
                    'Deine Eingabe \\(3+2\\) ist eine Addition und stimmt nicht mit \\(5-3\\) oder \\(5-2\\) ' .
                    'überein. Vorschlag: Schreibe z. B. \\(5-3\\) oder \\(5-2\\). Punkte: 0/1.","marks":0}',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Leider nicht richtig. Erwartet war eine Subtraktionsaufgabe der Form ___ - ___. ' .
                    'Deine Eingabe \\\\(3+2\\\\) ist eine Addition und stimmt nicht mit \\\\(5-3\\\\) oder \\\\(5-2\\\\) ' .
                    'überein. Vorschlag: Schreibe z. B. \\\\(5-3\\\\) oder \\\\(5-2\\\\). Punkte: 0/1.',
                'expectedmathjaxapplied' => true,
                'expectedmarks' => 0,
            ],
            [
                'json' => '{"feedback":"Richtig! Deine Eingabe \(3 \cdot 7\) ist gültig (auch \(7 \cdot 3\) ' .
                    'wäre korrekt). Punkte: 1/1.","marks":1}',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Richtig! Deine Eingabe \\\\(3 \cdot 7\\\\) ist gültig (auch \\\\(7 \cdot 3\\\\) ' .
                    'wäre korrekt). Punkte: 1/1.',
                'expectedmathjaxapplied' => true,
                'expectedmarks' => 1,
            ],
            [
                'json' => '{"feedback":"Richtig! Deine Eingabe \\(3 \cdot 7\\) ist gültig (auch \\(7 \cdot 3\\) ' .
                    'wäre korrekt). Punkte: 1/1.","marks":1}',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Richtig! Deine Eingabe \\\\(3 \\\\cdot 7\\\\) ist gültig (auch \\\\(7 \\\\cdot 3\\\\) ' .
                    'wäre korrekt). Punkte: 1/1.',
                'expectedmathjaxapplied' => true,
                'expectedmarks' => 1,
            ],
            [
                'json' => '{"feedback":"Richtig! Deine Eingabe \\\\(3 \cdot 7\\\\) ist gültig (auch \\\\(7 \cdot 3\\\\) ' .
                    'wäre korrekt). Punkte: 1/1.","marks":1}',
                'exceptionexpected' => false,
                'expectedfeedback' => 'Richtig! Deine Eingabe \\\\(3 \\\\cdot 7\\\\) ist gültig (auch \\\\(7 \\\\cdot 3\\\\) ' .
                    'wäre korrekt). Punkte: 1/1.',
                'expectedmathjaxapplied' => true,
                'expectedmarks' => 1,
            ],
            // phpcs:enable
        ];
    }

    /**
     * Test summarise_response() when teachers view quiz attempts and then
     * review them to see what has been saved in the response history table.
     *
     * @covers ::summarise_response()
     */
    public function test_summarise_response(): void {
        $this->resetAfterTest();

        // Create the aitext question under test.
        $questiontext = 'AI question text';
        $aitext = qtype_aitext_test_helper::make_aitext_question(['questiontext' => $questiontext]);
        $aitext->start_attempt(new question_attempt_step(), 1);

        $aitext->responseformat = 'editor';

        $this->assertEquals($questiontext, $aitext->summarise_response(
            ['answer' => $questiontext, 'answerformat' => FORMAT_HTML]
        ));
    }

    /**
     * Test summarise_response() falls back to the question's response format when the
     * response has no answerformat, e.g. responses submitted from older Moodle App versions.
     *
     * @covers ::summarise_response()
     */
    public function test_summarise_response_without_answerformat(): void {
        $this->resetAfterTest();

        $aitext = qtype_aitext_test_helper::make_aitext_question([]);
        $aitext->start_attempt(new question_attempt_step(), 1);

        // Editor formats fall back to HTML, so tags are removed.
        $aitext->responseformat = 'editor';
        $summary = $aitext->summarise_response(['answer' => '<p>First</p><p>Second</p>']);
        $this->assertStringNotContainsString('<p>', $summary);
        $this->assertStringContainsString('First', $summary);
        $this->assertStringContainsString('Second', $summary);

        // Plain formats fall back to plain text, so the text is kept as typed.
        $aitext->responseformat = 'plain';
        $this->assertEquals('x<y', $aitext->summarise_response(['answer' => 'x<y']));
    }

    /**
     * Test get_correct_response() returns null when there is no exemplar response.
     *
     * @covers ::get_correct_response()
     */
    public function test_get_correct_response_without_exemplar(): void {
        $this->resetAfterTest();
        set_config('enable_exemplar', 1, 'qtype_aitext');

        $aitext = qtype_aitext_test_helper::make_aitext_question([]);
        $this->assertNull($aitext->get_correct_response());

        // Whitespace only counts as no exemplar.
        $aitext->exemplar = "  \n ";
        $this->assertNull($aitext->get_correct_response());
        $this->assertNull($aitext->get_right_answer_summary());
    }

    /**
     * Test get_correct_response() returns the exemplar in the format used by the response field.
     *
     * @covers ::get_correct_response()
     */
    public function test_get_correct_response_with_exemplar(): void {
        $this->resetAfterTest();
        set_config('enable_exemplar', 1, 'qtype_aitext');

        $aitext = qtype_aitext_test_helper::make_aitext_question([]);
        $aitext->exemplar = "Frogs are amphibians.\nThey lay eggs in water.";

        // The editor gets the text converted to HTML.
        $aitext->responseformat = 'editor';
        $correct = $aitext->get_correct_response();
        $this->assertEquals(FORMAT_HTML, $correct['answerformat']);
        $this->assertStringContainsString('Frogs are amphibians.', $correct['answer']);
        $this->assertStringContainsString('<br', $correct['answer']);

        // Plain text formats get the text as typed.
        foreach (['plain', 'monospaced'] as $responseformat) {
            $aitext->responseformat = $responseformat;
            $this->assertEquals(
                ['answer' => "Frogs are amphibians.\nThey lay eggs in water.", 'answerformat' => FORMAT_PLAIN],
                $aitext->get_correct_response()
            );
        }

        $this->assertStringContainsString('amphibians', $aitext->get_right_answer_summary());
    }

    /**
     * Test get_correct_response() returns null when the exemplar feature is disabled.
     *
     * @covers ::get_correct_response
     */
    public function test_get_correct_response_exemplar_disabled(): void {
        $this->resetAfterTest();
        set_config('enable_exemplar', 1, 'qtype_aitext');

        $aitext = qtype_aitext_test_helper::make_aitext_question([]);
        $aitext->exemplar = 'Frogs are amphibians.';
        $this->assertNotNull($aitext->get_correct_response());

        set_config('enable_exemplar', 0, 'qtype_aitext');
        $this->assertNull($aitext->get_correct_response());
    }

    /**
     * Test the exemplar is saved from the form and loaded into the question instance.
     *
     * @covers \qtype_aitext::save_question_options
     * @covers \qtype_aitext::initialise_question_instance
     */
    public function test_exemplar_is_saved_and_loaded(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();
        set_config('enable_exemplar', 1, 'qtype_aitext');

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $generator->create_question_category([]);
        $question = $generator->create_question('aitext', 'plain', ['category' => $cat->id]);

        $formdata = \test_question_maker::get_question_form_data('aitext', 'plain');
        $formdata->id = $question->id;
        $formdata->context = \context::instance_by_id($cat->contextid);
        $formdata->exemplar = 'A model answer';

        \question_bank::get_qtype('aitext')->save_question_options($formdata);
        \question_bank::notify_question_edited($question->id);

        $loaded = \question_bank::load_question($question->id);
        $this->assertEquals('A model answer', $loaded->exemplar);
        $this->assertEquals(
            ['answer' => 'A model answer', 'answerformat' => FORMAT_PLAIN],
            $loaded->get_correct_response()
        );
    }

    /**
     * Test aitext is_same_response, used when scrolling beween questions
     *
     * @covers ::is_same_response()
     *
     * @return void
     */
    public function test_is_same_response(): void {
        $this->resetAfterTest();

        $aitext = qtype_aitext_test_helper::make_aitext_question([]);

        $aitext->responsetemplate = '';

        $aitext->start_attempt(new question_attempt_step(), 1);

        $this->assertTrue($aitext->is_same_response(
            [],
            ['answer' => '']
        ));

        $this->assertTrue($aitext->is_same_response(
            ['answer' => ''],
            ['answer' => '']
        ));

        $this->assertTrue($aitext->is_same_response(
            ['answer' => ''],
            []
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => 'Hello'],
            []
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => 'Hello'],
            ['answer' => '']
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => 0],
            ['answer' => '']
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => ''],
            ['answer' => 0]
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => '0'],
            ['answer' => '']
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => ''],
            ['answer' => '0']
        ));
    }


    /**
     * Test aitext is_same_response, used when scrolling beween questions
     *
     * @covers ::is_same_response_with_template()
     */
    public function test_is_same_response_with_template(): void {
        $this->resetAfterTest();
        $aitext = qtype_aitext_test_helper::make_aitext_question([]);

        $aitext->responsetemplate = 'Once upon a time';

        $aitext->start_attempt(new question_attempt_step(), 1);

        $this->assertTrue($aitext->is_same_response(
            [],
            ['answer' => 'Once upon a time']
        ));

        $this->assertTrue($aitext->is_same_response(
            ['answer' => ''],
            ['answer' => 'Once upon a time']
        ));

        $this->assertTrue($aitext->is_same_response(
            ['answer' => 'Once upon a time'],
            ['answer' => '']
        ));

        $this->assertTrue($aitext->is_same_response(
            ['answer' => ''],
            []
        ));

        $this->assertTrue($aitext->is_same_response(
            ['answer' => 'Once upon a time'],
            []
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => 0],
            ['answer' => '']
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => ''],
            ['answer' => 0]
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => '0'],
            ['answer' => '']
        ));

        $this->assertFalse($aitext->is_same_response(
            ['answer' => ''],
            ['answer' => '0']
        ));
    }

    /**
     * Verify that a real quiz attempt resolves the request context to the quiz module context.
     *
     * @covers ::get_contextid_for_ai_request
     */
    public function test_get_contextid_for_ai_request_uses_quiz_attempt_context(): void {
        $this->resetAfterTest();

        // To verify that we really return the current quiz activity's context we avoid creating the question in the same context of
        // course, but use another quiz's question bank in a different course.
        $bankcourse = $this->getDataGenerator()->create_course();
        $bankquiz = $this->getDataGenerator()->create_module('quiz', ['course' => $bankcourse->id]);
        $bankcontext = \context_module::instance($bankquiz->cmid);

        // Create question in the question bank quiz context.
        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $questioncategory = $questiongenerator->create_question_category([
            'contextid' => $bankcontext->id,
        ]);
        $questionrecord = $questiongenerator->create_question('aitext', 'editor', [
            'category' => $questioncategory->id,
        ]);

        // Create quiz in different course.
        $quizcourse = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');
        $quiz = $quizgenerator->create_instance([
            'course' => $quizcourse->id,
            'questionsperpage' => 0,
            'grade' => 1.0,
            'sumgrades' => 1.0,
        ]);

        quiz_add_quiz_question($questionrecord->id, $quiz);

        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $student->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);

        $timenow = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $timenow, false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $timenow);
        quiz_attempt_save_started($quizobj, $quba, $attempt);

        $loadedquba = \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        $firststep = $loadedquba->get_question_attempt(1)->get_step(0);
        $this->assertNotNull($firststep->get_id());

        $aitext = \question_bank::load_question($questionrecord->id);
        $this->assertEquals($bankcontext->id, (int) $aitext->contextid);
        $this->assertNotEquals($quizobj->get_context()->id, (int) $aitext->contextid);

        $aitext->apply_attempt_state($firststep);
        $resolvedcontextid = $aitext->get_contextid_for_ai_request();

        $this->assertEquals($quizobj->get_context()->id, $resolvedcontextid);
    }

    /**
     * Verify that preview usage resolves to the module context where preview is executed.
     *
     * @covers ::get_contextid_for_ai_request
     */
    public function test_get_contextid_for_ai_request_uses_module_context_in_preview(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $bankquiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $bankcontext = \context_module::instance($bankquiz->cmid);

        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $questioncategory = $questiongenerator->create_question_category([
            'contextid' => \context_course::instance($course->id)->id,
        ]);
        $questionrecord = $questiongenerator->create_question('aitext', 'editor', [
            'category' => $questioncategory->id,
        ]);
        $aitext = \question_bank::load_question($questionrecord->id);

        $previewquba = \question_engine::make_questions_usage_by_activity('core_question_preview', $bankcontext);
        $previewquba->set_preferred_behaviour('deferredfeedback');
        $slot = $previewquba->add_question($aitext, 1);
        $previewquba->start_all_questions();
        \question_engine::save_questions_usage_by_activity($previewquba);

        $previewquba = \question_engine::load_questions_usage_by_activity($previewquba->get_id());
        $firststep = $previewquba->get_question_attempt($slot)->get_step(0);
        $this->assertNotNull($firststep->get_id());

        $this->assertNotEquals($bankcontext->id, $aitext->contextid);

        $aitext->apply_attempt_state($firststep);
        $resolvedcontextid = $aitext->get_contextid_for_ai_request();

        $this->assertEquals($bankcontext->id, $resolvedcontextid);
    }

    /**
     * Verify that question preview with user context falls back to question bank context.
     *
     * @covers ::get_contextid_for_ai_request
     */
    public function test_get_contextid_for_ai_request_ignores_user_context_in_preview(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $bankquiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $bankcontext = \context_module::instance($bankquiz->cmid);

        $usercontext = \context_user::instance($USER->id);

        $questiongenerator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $questioncategory = $questiongenerator->create_question_category([
            'contextid' => $bankcontext->id,
        ]);
        $questionrecord = $questiongenerator->create_question('aitext', 'editor', [
            'category' => $questioncategory->id,
        ]);
        $aitext = \question_bank::load_question($questionrecord->id);

        $previewquba = \question_engine::make_questions_usage_by_activity('core_question_preview', $usercontext);
        $previewquba->set_preferred_behaviour('deferredfeedback');
        $slot = $previewquba->add_question($aitext, 1);
        $previewquba->start_all_questions();
        \question_engine::save_questions_usage_by_activity($previewquba);

        $previewquba = \question_engine::load_questions_usage_by_activity($previewquba->get_id());
        $firststep = $previewquba->get_question_attempt($slot)->get_step(0);
        $this->assertNotNull($firststep->get_id());

        // Verify that the preview quba is actually using the user context.
        $this->assertEquals($usercontext->id, $previewquba->get_owning_context()->id);

        $aitext->apply_attempt_state($firststep);
        $resolvedcontextid = $aitext->get_contextid_for_ai_request();

        // Assert that the resolved context is not returning the user context, but the question bank context instead.
        $this->assertNotEquals($usercontext->id, $resolvedcontextid);
        $this->assertEquals($bankcontext->id, $resolvedcontextid);
    }

    /**
     * Invoke the protected llm_translate() on a mock and return the prompt it sends to the LLM.
     *
     * The perform_request() call (which would hit an external LLM) is mocked so the test can
     * capture the prompt string that llm_translate() builds, without any network access.
     *
     * @param string $text the text passed to llm_translate().
     * @return string the prompt string handed to perform_request().
     */
    protected function capture_translate_prompt(string $text): string {
        $captured = '';
        $mock = $this->getMockBuilder(\qtype_aitext_question::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['perform_request'])
            ->getMock();
        $mock->method('perform_request')->willReturnCallback(
            function (string $prompt, string $purpose = 'feedback') use (&$captured): string {
                $captured = $prompt;
                return '"TRANSLATED"';
            }
        );

        $method = new \ReflectionMethod(\qtype_aitext_question::class, 'llm_translate');
        $method->setAccessible(true);
        $method->invoke($mock, $text);

        return $captured;
    }

    /**
     * Issue #72: the translation prompt must name the target language, not the ISO code.
     *
     * Reproduces the bug where current_language() ('et') was placed in the prompt verbatim
     * ('... into et'), which LLMs do not reliably map to a language, causing the disclaimer to
     * be returned in an arbitrary language (Dutch, Malay, ...). After the fix the prompt must
     * contain the resolved language name from langconfig instead of the bare code.
     *
     * @covers ::llm_translate()
     */
    public function test_llm_translate_prompt_uses_language_name(): void {
        global $SESSION;
        $this->resetAfterTest();
        set_config('translatepostfix', 1, 'qtype_aitext');
        // Force a non-English language. Set forcelang directly rather than via
        // force_current_language(), which silently ignores languages whose pack is not installed.
        $SESSION->forcelang = 'et';

        $prompt = $this->capture_translate_prompt('Response provided by an AI system');

        // The resolved language name (e.g. "Eesti", or the langconfig fallback) must appear.
        $languagename = get_string('thislanguage', 'langconfig');
        $this->assertStringContainsString('into ' . $languagename, $prompt);

        // The bare two-letter code must NOT be used as the translation target.
        $this->assertStringNotContainsString('into et', $prompt);
    }

    /**
     * Issue #72: the language and the trailing instruction must be separated.
     *
     * Reproduces the concatenation bug: current_language() . 'Only return...' produced
     * '... into etOnly return the exact text', gluing the language token to the next word.
     * After the fix a separator must sit between the language name and "Only return".
     *
     * @covers ::llm_translate()
     */
    public function test_llm_translate_prompt_separates_instruction(): void {
        global $SESSION;
        $this->resetAfterTest();
        set_config('translatepostfix', 1, 'qtype_aitext');
        // Force a non-English language. Set forcelang directly rather than via
        // force_current_language(), which silently ignores languages whose pack is not installed.
        $SESSION->forcelang = 'et';

        $prompt = $this->capture_translate_prompt('Response provided by an AI system');

        $languagename = get_string('thislanguage', 'langconfig');
        // The instruction must be delimited, not glued to the language name ("EestiOnly").
        $this->assertStringNotContainsString($languagename . 'Only', $prompt);
        $this->assertStringContainsString('. Only return the exact text', $prompt);
    }
}
