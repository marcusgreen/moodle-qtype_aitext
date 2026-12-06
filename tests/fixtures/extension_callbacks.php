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

namespace qtype_aitext\fixtures;

use qtype_aitext\hook\after_question_saved;
use qtype_aitext\hook\collect_extensions;

/**
 * Listeners for two fake extensions, tool_fixtureone and tool_fixturetwo, used in tests.
 *
 * tool_fixtureone adds a link for the preview and response tester tags, and a form element for
 * the response tester. tool_fixturetwo adds a link for the preview and the top of the edit form. Set the static flags to
 * make tool_fixturetwo misbehave.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class extension_callbacks {
    /** @var bool Make tool_fixturetwo throw while the hook is dispatched. */
    public static bool $twothrows = false;

    /** @var bool Make tool_fixturetwo add a form element without its component prefix. */
    public static bool $twobadname = false;

    /** @var int[] Question ids tool_fixtureone was told about through after_question_saved. */
    public static array $saved = [];

    /**
     * Reset the flags between tests.
     */
    public static function reset(): void {
        self::$twothrows = false;
        self::$twobadname = false;
        self::$saved = [];
    }

    /**
     * Listener for tool_fixtureone.
     *
     * @param collect_extensions $hook
     */
    public static function one(collect_extensions $hook): void {
        if ($hook->is_tag(collect_extensions::TAG_DISCOVER)) {
            $hook->register('tool_fixtureone', 'Fixture one');
            return;
        }
        if ($hook->is_tag(collect_extensions::TAG_PREVIEW) || $hook->is_tag(collect_extensions::TAG_EDITFORM_TESTER)) {
            $url = new \moodle_url('/admin/tool/fixtureone/index.php', ['id' => $hook->get_question()->id]);
            $hook->add_link('tool_fixtureone', new \action_link($url, 'Fixture one link'));
        }
        if ($hook->is_tag(collect_extensions::TAG_EDITFORM_TESTER)) {
            $hook->add_form_elements('tool_fixtureone', function (\MoodleQuickForm $mform, ?\stdClass $question): array {
                $mform->setType('tool_fixtureone_expected', PARAM_INT);
                return [$mform->createElement('text', 'tool_fixtureone_expected', 'Expected')];
            });
        }
    }

    /**
     * Listener for tool_fixturetwo.
     *
     * @param collect_extensions $hook
     */
    public static function two(collect_extensions $hook): void {
        if ($hook->is_tag(collect_extensions::TAG_DISCOVER)) {
            $hook->register('tool_fixturetwo', 'Fixture two');
            return;
        }
        if (self::$twothrows) {
            throw new \moodle_exception('error');
        }
        if ($hook->is_tag(collect_extensions::TAG_PREVIEW) || $hook->is_tag(collect_extensions::TAG_EDITFORM_TOP)) {
            $url = new \moodle_url('/admin/tool/fixturetwo/index.php');
            $hook->add_link('tool_fixturetwo', new \action_link($url, 'Fixture two link'));
        }
        if ($hook->is_tag(collect_extensions::TAG_EDITFORM_TESTER) && self::$twobadname) {
            $hook->add_form_elements('tool_fixturetwo', function (\MoodleQuickForm $mform, ?\stdClass $question): array {
                return [$mform->createElement('text', 'questiontext', 'Clashes with AIText')];
            });
        }
    }

    /**
     * after_question_saved listener for tool_fixtureone.
     *
     * @param after_question_saved $hook
     */
    public static function one_saved(after_question_saved $hook): void {
        self::$saved[] = $hook->get_questionid();
    }

    /**
     * after_question_saved listener for tool_fixturetwo. Throws when $twothrows is set.
     *
     * @param after_question_saved $hook
     */
    public static function two_saved(after_question_saved $hook): void {
        if (self::$twothrows) {
            throw new \moodle_exception('error');
        }
    }
}
