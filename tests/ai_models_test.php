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

use GuzzleHttp\Psr7\Response;
use qtype_aitext\local\ai_models;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/aitext/tests/helper.php');
require_once($CFG->dirroot . '/question/type/aitext/question.php');
require_once($CFG->dirroot . '/question/type/aitext/classes/external.php');

/**
 * Tests for choosing the model of a question from the Generic OpenAI compatible AI provider.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_aitext\local\ai_models
 * @covers     \qtype_aitext_question::perform_request
 * @covers     \qtype_aitext_external::fetch_ai_grade
 */
final class ai_models_test extends \advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        if (!class_exists(\aiprovider_genericopenai\model_override::class)) {
            $this->markTestSkipped('aiprovider_genericopenai with model_override is not installed');
        }
        $this->resetAfterTest();
        set_config('backend', 'core_ai_subsystem', 'qtype_aitext');
    }

    protected function tearDown(): void {
        \qtype_aitext_question::$livetest = false;
        parent::tearDown();
    }

    /**
     * Create an enabled aiprovider_genericopenai instance that can generate text.
     *
     * @param bool $allowoverride Whether the instance allows plugins to override the model.
     * @param string[] $servermodels The models the API server is taken to list.
     * @return \core_ai\provider
     */
    private function create_provider(bool $allowoverride, array $servermodels): \core_ai\provider {
        $provider = \core\di::get(\core_ai\manager::class)->create_provider_instance(
            classname: '\aiprovider_genericopenai\provider',
            name: 'generic',
            enabled: true,
            config: [
                'apiendpoint' => 'https://api.example.com/v1',
                'apikey' => '123',
                'allowmodeloverride' => $allowoverride ? 1 : 0,
            ],
            actionconfig: [
                \core_ai\aiactions\generate_text::class => [
                    'enabled' => true,
                    'settings' => [
                        'model' => 'admin-model',
                        'endpoint' => '',
                        'systeminstruction' => '',
                    ],
                ],
            ],
        );
        // Remember the server models, so the server is not asked for them.
        \aiprovider_genericopenai\model_registry::set_server_models($provider, $servermodels);
        return $provider;
    }

    /**
     * Test no models are offered when the core AI subsystem is not the backend.
     */
    public function test_no_models_for_other_backend(): void {
        $this->create_provider(true, ['model-a']);
        set_config('backend', 'tool_aimanager', 'qtype_aitext');

        $this->assertSame([], ai_models::get_genericopenai_providers());
        $this->assertSame([], ai_models::get_model_options());
        $this->assertFalse(ai_models::is_override_disabled());
    }

    /**
     * Test the models of an instance that allows the override are offered.
     */
    public function test_model_options(): void {
        $this->create_provider(true, ['model-a', 'model-b']);

        $this->assertSame(['model-a' => 'model-a', 'model-b' => 'model-b'], ai_models::get_model_options());
        $this->assertFalse(ai_models::is_override_disabled());
    }

    /**
     * Test no models are offered when no instance allows the override.
     */
    public function test_override_disabled(): void {
        $this->create_provider(false, ['model-a']);

        $this->assertSame([], ai_models::get_model_options());
        $this->assertTrue(ai_models::is_override_disabled());
    }

    /**
     * Test no models are offered, and no hint is needed, when there is no instance.
     */
    public function test_no_provider(): void {
        $this->assertSame([], ai_models::get_model_options());
        $this->assertFalse(ai_models::is_override_disabled());
        $this->assertNull(ai_models::get_default_model());
    }

    /**
     * Test the default model is the Generate text model of the provider instance, for the core AI subsystem only.
     */
    public function test_default_model(): void {
        $this->create_provider(true, ['model-a']);

        $this->assertSame('admin-model', ai_models::get_default_model());

        set_config('backend', 'tool_aimanager', 'qtype_aitext');
        $this->assertNull(ai_models::get_default_model());
    }

    /**
     * Provide the question model and the model expected in the request.
     *
     * @return array
     */
    public static function request_model_provider(): array {
        return [
            'question model is sent' => ['model-b', 'model-b'],
            'provider default is sent for no model' => ['', 'admin-model'],
        ];
    }

    /**
     * Test a request sends the model of the question, or the provider default.
     *
     * @dataProvider request_model_provider
     * @param string $questionmodel The model of the question.
     * @param string $expected The model expected in the request.
     */
    public function test_perform_request_sends_question_model(string $questionmodel, string $expected): void {
        $this->setAdminUser();
        $this->create_provider(true, ['model-a', 'model-b']);
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append(new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'chatcmpl-1',
            'model' => $expected,
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Feedback'], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
        ])));

        $question = \qtype_aitext_test_helper::make_aitext_question(['model' => $questionmodel]);
        $question->contextid = \context_system::instance()->id;
        \qtype_aitext_question::$livetest = true;

        $this->assertEquals('Feedback', $question->perform_request('Give feedback'));
        $this->assertCount(1, $history);
        $this->assertEquals($expected, json_decode((string) $history[0]['request']->getBody())->model);
    }

    /**
     * Test a model from the client is only used if the backend offers it.
     */
    public function test_request_model(): void {
        $this->create_provider(true, ['model-a', 'model-b']);

        $this->assertSame('model-b', ai_models::get_request_model('model-b'));
        $this->assertSame('model-b', ai_models::get_request_model(' model-b '));
        $this->assertSame('', ai_models::get_request_model(''));
        $this->assertSame('', ai_models::get_request_model('not-offered'));

        set_config('backend', 'tool_aimanager', 'qtype_aitext');
        set_config('model', 'gpt-4, gpt-4o', 'tool_aiconnect');
        $this->assertSame('gpt-4o', ai_models::get_request_model('gpt-4o'));
        $this->assertSame('', ai_models::get_request_model('model-b'));

        set_config('backend', 'local_ai_manager', 'qtype_aitext');
        $this->assertSame('', ai_models::get_request_model('gpt-4o'));
    }

    /**
     * Test the tool_aiconnect models are trimmed, with blank and repeated names left out.
     */
    public function test_aiconnect_models(): void {
        set_config('model', '', 'tool_aiconnect');
        $this->assertSame([], ai_models::get_aiconnect_models());

        set_config('model', ' gpt-4, gpt-4o,,gpt-4 ', 'tool_aiconnect');
        $this->assertSame(['gpt-4', 'gpt-4o'], ai_models::get_aiconnect_models());
    }

    /**
     * Test the model select of the question form offers the provider default and the Generic OpenAI models.
     */
    public function test_form_options_genericopenai(): void {
        $this->create_provider(true, ['model-a', 'model-b']);
        $default = get_string('modelproviderdefaultnamed', 'qtype_aitext', 'admin-model');

        $this->assertSame(
            ['' => $default, 'model-a' => 'model-a', 'model-b' => 'model-b'],
            ai_models::get_form_options()
        );
        // A saved model the provider no longer offers is kept.
        $this->assertSame(
            ['' => $default, 'model-a' => 'model-a', 'model-b' => 'model-b',
                'old-model' => get_string('modelnotoffered', 'qtype_aitext', 'old-model')],
            ai_models::get_form_options('old-model')
        );
        $this->assertSame('', ai_models::get_hidden_model());
    }

    /**
     * Test the question form has a hidden model field when the provider offers no models to choose.
     */
    public function test_form_options_hidden(): void {
        $this->create_provider(false, ['model-a']);

        $this->assertSame([], ai_models::get_form_options('model-a'));
        $this->assertSame('', ai_models::get_hidden_model());
    }

    /**
     * Test the model select of the question form offers the tool_aiconnect models with the tool_aimanager backend.
     */
    public function test_form_options_aiconnect(): void {
        set_config('backend', 'tool_aimanager', 'qtype_aitext');

        // A single model gives a hidden field with that model.
        set_config('model', 'gpt-4', 'tool_aiconnect');
        $this->assertSame([], ai_models::get_form_options());
        $this->assertSame('gpt-4', ai_models::get_hidden_model());

        set_config('model', 'gpt-4, gpt-4o', 'tool_aiconnect');
        $this->assertSame(['gpt-4' => 'gpt-4', 'gpt-4o' => 'gpt-4o'], ai_models::get_form_options());
        $this->assertSame(
            ['gpt-4' => 'gpt-4', 'gpt-4o' => 'gpt-4o', 'gpt-3' => get_string('modelnotoffered', 'qtype_aitext', 'gpt-3')],
            ai_models::get_form_options('gpt-3')
        );

        // The tool_aiconnect models are not offered with other backends.
        set_config('backend', 'local_ai_manager', 'qtype_aitext');
        $this->assertSame([], ai_models::get_form_options());
        $this->assertSame('', ai_models::get_hidden_model());
    }

    /**
     * Provide the model chosen on the form and the model expected in the request.
     *
     * @return array
     */
    public static function fetch_ai_grade_model_provider(): array {
        return [
            'chosen model is sent' => ['model-b', 'model-b'],
            'provider default is sent for no model' => ['', 'admin-model'],
            'provider default is sent for a model not offered' => ['not-offered', 'admin-model'],
        ];
    }

    /**
     * Test evaluating a response on the question form sends the model chosen on the form.
     *
     * @dataProvider fetch_ai_grade_model_provider
     * @param string $formmodel The model chosen on the form.
     * @param string $expected The model expected in the request.
     */
    public function test_fetch_ai_grade_sends_form_model(string $formmodel, string $expected): void {
        $this->setAdminUser();
        $this->create_provider(true, ['model-a', 'model-b']);
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append(new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'chatcmpl-1',
            'model' => $expected,
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => '{"feedback": "Good", "marks": 1}'],
                'finish_reason' => 'stop',
            ]],
            'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1],
        ])));
        \qtype_aitext_question::$livetest = true;

        \qtype_aitext_external::fetch_ai_grade(
            'A response',
            1,
            'Give feedback',
            'One mark for any answer',
            'A question',
            \context_system::instance()->id,
            $formmodel,
        );
        // The external class uses the external API class names deprecated in Moodle 4.2.
        $this->resetDebugging();

        $this->assertCount(1, $history);
        $this->assertEquals($expected, json_decode((string) $history[0]['request']->getBody())->model);
    }
}
