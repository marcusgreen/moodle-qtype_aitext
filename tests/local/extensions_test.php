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

namespace qtype_aitext\local;

use core\di;
use core\hook\manager;
use PHPUnit\Framework\Attributes\CoversClass;
use qtype_aitext\fixtures\extension_callbacks;
use qtype_aitext\hook\after_question_saved;
use qtype_aitext\hook\collect_extensions;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/formslib.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/../fixtures/extension_callbacks.php');

#[CoversClass(extensions::class)]
#[CoversClass(collect_extensions::class)]
#[CoversClass(after_question_saved::class)]
/**
 * Tests for the extension hooks and the extensions helper.
 *
 * Two fake extensions, tool_fixtureone and tool_fixturetwo, listen to the hooks.
 * See tests/fixtures/extension_callbacks.php for what each one adds.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_aitext\local\extensions
 * @covers     \qtype_aitext\hook\collect_extensions
 * @covers     \qtype_aitext\hook\after_question_saved
 */
final class extensions_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        extension_callbacks::reset();
        di::set(manager::class, manager::phpunit_get_instance([
            'tool_fixtureone' => __DIR__ . '/../fixtures/extension_hooks_one.php',
            'tool_fixturetwo' => __DIR__ . '/../fixtures/extension_hooks_two.php',
        ]));
    }

    /**
     * Create an AIText question as the admin.
     *
     * @return \stdClass the question
     */
    private function create_question(): \stdClass {
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        return $generator->create_question('aitext', 'editor', ['category' => $category->id]);
    }

    /**
     * Get the link texts from a hook, in order.
     *
     * @param collect_extensions $hook
     * @return string[]
     */
    private function link_texts(collect_extensions $hook): array {
        return array_map(fn(\action_link $link) => (string) $link->text, extensions::get_links($hook));
    }

    /**
     * Enable extensions in the admin setting.
     *
     * @param string[] $components
     */
    private function enable(array $components): void {
        set_config(extensions::SETTING, implode(',', $components), 'qtype_aitext');
    }

    public function test_discover_lists_every_extension(): void {
        $this->assertSame(
            ['tool_fixtureone' => 'Fixture one', 'tool_fixturetwo' => 'Fixture two'],
            extensions::discover()
        );
    }

    public function test_get_enabled_parses_setting(): void {
        $this->assertSame([], extensions::get_enabled());
        set_config(extensions::SETTING, ' tool_fixtureone, ,tool_fixturetwo ', 'qtype_aitext');
        $this->assertSame(['tool_fixtureone', 'tool_fixturetwo'], extensions::get_enabled());
    }

    public function test_nothing_collected_when_none_enabled(): void {
        $question = $this->create_question();
        $hook = extensions::collect(collect_extensions::TAG_PREVIEW, $question);
        $this->assertSame([], $hook->get_links());
        $this->assertSame('', extensions::render_links($hook));
    }

    public function test_only_enabled_extensions_are_returned(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixturetwo']);
        $hook = extensions::collect(collect_extensions::TAG_PREVIEW, $question);
        $this->assertSame(['Fixture two link'], $this->link_texts($hook));
    }

    public function test_listeners_only_add_items_for_their_tags(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixtureone', 'tool_fixturetwo']);

        // Listeners run in priority order, not install order, so the order is not checked.
        $preview = extensions::collect(collect_extensions::TAG_PREVIEW, $question);
        $this->assertEqualsCanonicalizing(['Fixture one link', 'Fixture two link'], $this->link_texts($preview));

        $tester = extensions::collect(collect_extensions::TAG_EDITFORM_TESTER, $question);
        $this->assertSame(['Fixture one link'], $this->link_texts($tester));

        $top = extensions::collect(collect_extensions::TAG_EDITFORM_TOP, $question);
        $this->assertSame(['Fixture two link'], $this->link_texts($top));
    }

    public function test_nothing_collected_for_unsaved_question(): void {
        $this->setAdminUser();
        $this->enable(['tool_fixtureone']);
        $hook = extensions::collect(collect_extensions::TAG_PREVIEW, (object) ['qtype' => 'aitext']);
        $this->assertSame([], $hook->get_links());
    }

    public function test_nothing_collected_without_edit_capability(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixtureone']);
        $this->setUser($this->getDataGenerator()->create_user());
        $hook = extensions::collect(collect_extensions::TAG_PREVIEW, $question);
        $this->assertSame([], $hook->get_links());
    }

    public function test_render_links(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixtureone', 'tool_fixturetwo']);
        $html = extensions::render_links(extensions::collect(collect_extensions::TAG_PREVIEW, $question));
        $this->assertStringContainsString('class="qtype_aitext-extensions"', $html);
        $this->assertStringContainsString('Fixture one link', $html);
        $this->assertStringContainsString(' | ', $html);
        $this->assertStringContainsString('Fixture two link', $html);
    }

    public function test_throwing_listener_only_loses_its_own_items(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixtureone', 'tool_fixturetwo']);
        extension_callbacks::$twothrows = true;
        $hook = extensions::collect(collect_extensions::TAG_PREVIEW, $question);
        $this->assertDebuggingCalled();
        $this->assertSame(['Fixture one link'], $this->link_texts($hook));
    }

    public function test_form_elements_are_added_before_element(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixtureone']);
        $mform = new \MoodleQuickForm('test', 'post', '');
        $mform->addElement('text', 'first', 'First');
        $mform->addElement('text', 'last', 'Last');

        $hook = extensions::collect(collect_extensions::TAG_EDITFORM_TESTER, $question);
        extensions::apply_form_elements($hook, $mform, 'last');

        $names = array_map(fn($element) => $element->getName(), $mform->_elements);
        $this->assertSame(['first', 'tool_fixtureone_expected', 'last'], $names);
    }

    public function test_form_element_without_prefix_is_rejected(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixtureone', 'tool_fixturetwo']);
        extension_callbacks::$twobadname = true;
        $mform = new \MoodleQuickForm('test', 'post', '');

        $hook = extensions::collect(collect_extensions::TAG_EDITFORM_TESTER, $question);
        extensions::apply_form_elements($hook, $mform);

        $this->assertDebuggingCalled();
        $this->assertTrue($mform->elementExists('tool_fixtureone_expected'));
        $this->assertFalse($mform->elementExists('questiontext'));
    }

    public function test_question_saved_dispatches_only_when_enabled(): void {
        extensions::question_saved(42, new \stdClass());
        $this->assertSame([], extension_callbacks::$saved);

        $this->enable(['tool_fixtureone']);
        extensions::question_saved(42, new \stdClass());
        $this->assertSame([42], extension_callbacks::$saved);
    }

    public function test_question_saved_skips_disabled_extensions(): void {
        $this->enable(['tool_fixturetwo']);
        extensions::question_saved(42, new \stdClass());
        $this->assertSame([], extension_callbacks::$saved);
    }

    public function test_failed_save_is_shown_to_user(): void {
        $this->enable(['tool_fixtureone', 'tool_fixturetwo']);
        extension_callbacks::$twothrows = true;

        extensions::question_saved(42, new \stdClass());

        $this->assertDebuggingCalled();
        $this->assertSame([42], extension_callbacks::$saved);
        $notifications = \core\notification::fetch();
        $this->assertCount(1, $notifications);
        $this->assertSame(\core\output\notification::NOTIFY_ERROR, $notifications[0]->get_message_type());
        $this->assertStringContainsString('tool_fixturetwo', $notifications[0]->get_message());
    }

    public function test_successful_save_shows_no_error(): void {
        $this->enable(['tool_fixtureone', 'tool_fixturetwo']);

        extensions::question_saved(42, new \stdClass());

        $this->assertSame([42], extension_callbacks::$saved);
        $this->assertSame([], \core\notification::fetch());
    }

    public function test_phpunit_redirect_replaces_listeners(): void {
        $question = $this->create_question();
        $this->enable(['tool_fixtureone', 'tool_fixturetwo']);
        $redirected = [];
        di::get(manager::class)->phpunit_redirect_hook(
            collect_extensions::class,
            function (collect_extensions $hook) use (&$redirected): void {
                $redirected[] = $hook->get_tag();
            }
        );

        $hook = extensions::collect(collect_extensions::TAG_PREVIEW, $question);

        $this->assertSame([collect_extensions::TAG_PREVIEW], $redirected);
        $this->assertSame([], $hook->get_links());
    }

    public function test_phpunit_redirect_receives_saved_question(): void {
        $this->enable(['tool_fixtureone']);
        $redirected = [];
        di::get(manager::class)->phpunit_redirect_hook(
            after_question_saved::class,
            function (after_question_saved $hook) use (&$redirected): void {
                $redirected[] = $hook->get_questionid();
            }
        );

        extensions::question_saved(42, new \stdClass());

        $this->assertSame([42], $redirected);
        $this->assertSame([], extension_callbacks::$saved);
    }

    public function test_invalid_component_is_rejected(): void {
        $hook = new collect_extensions(collect_extensions::TAG_PREVIEW, (object) ['id' => 1]);
        $this->expectException(\coding_exception::class);
        $hook->add_link('Not a component', new \action_link(new \moodle_url('/'), 'X'));
    }

    public function test_setting_lists_extensions_and_saves_choice(): void {
        $this->setAdminUser();
        $page = admin_get_root(true, true)->locate('qtypesettingaitext');
        $setting = null;
        foreach ($page->settings as $candidate) {
            if ($candidate->name === extensions::SETTING) {
                $setting = $candidate;
            }
        }
        $this->assertInstanceOf(\admin_setting_configmulticheckbox::class, $setting);
        $setting->load_choices();
        $this->assertSame(['tool_fixtureone', 'tool_fixturetwo'], array_keys($setting->choices));

        $this->assertSame('', $setting->write_setting(['tool_fixturetwo' => 1, 'tool_fixtureone' => 0]));
        $this->assertSame(['tool_fixturetwo'], extensions::get_enabled());
    }
}
