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

use core\hook\manager;
use html_writer;
use qtype_aitext\hook\after_question_saved;
use qtype_aitext\hook\collect_extensions;

/**
 * Dispatches the extension hooks and filters the results.
 *
 * Only extensions enabled in the qtype_aitext/enabledextensions setting are shown, and only to
 * users who can edit the question. A listener that throws is logged with debugging() and only
 * loses its own items; other extensions and the question itself are not affected.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class extensions {
    /** @var string Name of the admin setting that lists the enabled components. */
    public const SETTING = 'enabledextensions';

    /**
     * Get the components the admin has enabled.
     *
     * @return string[]
     */
    public static function get_enabled(): array {
        $config = get_config('qtype_aitext', self::SETTING);
        if (empty($config)) {
            return [];
        }
        return array_values(array_filter(array_map('trim', explode(',', $config))));
    }

    /**
     * List every installed extension, enabled or not, for the admin setting.
     *
     * @return string[] display names keyed by component
     */
    public static function discover(): array {
        $hook = new collect_extensions(collect_extensions::TAG_DISCOVER);
        self::dispatch($hook);
        $registered = $hook->get_registered();
        ksort($registered);
        return $registered;
    }

    /**
     * Collect the items for one place in the AIText screens.
     *
     * Nothing is dispatched for a question that has not been saved yet, when no extension is
     * enabled, or when the user cannot edit the question. The hook is then returned empty.
     *
     * @param string $tag one of the collect_extensions::TAG_ constants
     * @param \stdClass|\question_definition $question the question, which must have an id
     * @param \context|null $context the context of the question
     * @return collect_extensions
     */
    public static function collect(
        string $tag,
        \stdClass|\question_definition $question,
        ?\context $context = null
    ): collect_extensions {
        $hook = new collect_extensions($tag, $question, $context);
        if ($tag === collect_extensions::TAG_DISCOVER || empty($question->id) || !self::get_enabled()) {
            return $hook;
        }
        if (!self::can_edit($question)) {
            return $hook;
        }
        self::dispatch($hook, self::get_enabled());
        return $hook;
    }

    /**
     * Get the links from enabled extensions, in the order they were added.
     *
     * @param collect_extensions $hook
     * @return \action_link[]
     */
    public static function get_links(collect_extensions $hook): array {
        $links = array_intersect_key($hook->get_links(), array_flip(self::get_enabled()));
        return $links ? array_merge(...array_values($links)) : [];
    }

    /**
     * Render the links from enabled extensions.
     *
     * @param collect_extensions $hook
     * @return string HTML, or an empty string when there are no links
     */
    public static function render_links(collect_extensions $hook): string {
        global $OUTPUT;
        $html = [];
        foreach (self::get_links($hook) as $link) {
            $html[] = $OUTPUT->render($link);
        }
        if (!$html) {
            return '';
        }
        return html_writer::div(implode(' | ', $html), 'qtype_aitext-extensions');
    }

    /**
     * Add the form elements from enabled extensions.
     *
     * Each callback runs separately, so one that throws or returns a badly named element only
     * loses its own elements.
     *
     * @param collect_extensions $hook
     * @param \MoodleQuickForm $mform
     * @param string|null $before name of the element to insert before, null to add at the end
     */
    public static function apply_form_elements(collect_extensions $hook, \MoodleQuickForm $mform, ?string $before = null): void {
        $callbacks = array_intersect_key($hook->get_form_callbacks(), array_flip(self::get_enabled()));
        foreach ($callbacks as $component => $componentcallbacks) {
            foreach ($componentcallbacks as $callback) {
                try {
                    $elements = $callback($mform, $hook->get_question());
                    self::check_element_names($component, $elements);
                } catch (\Throwable $e) {
                    debugging("qtype_aitext extension {$component} failed to add form elements: " .
                        $e->getMessage(), DEBUG_DEVELOPER);
                    continue;
                }
                foreach ($elements as $element) {
                    if ($before !== null && $mform->elementExists($before)) {
                        $mform->insertElementBefore($element, $before);
                    } else {
                        $mform->addElement($element);
                    }
                }
            }
        }
    }

    /**
     * Tell enabled extensions that a question was saved.
     *
     * @param int $questionid id of the saved question
     * @param \stdClass $formdata data submitted by the edit form
     * @param \context|null $context the context of the question
     */
    public static function question_saved(int $questionid, \stdClass $formdata, ?\context $context = null): void {
        $enabled = self::get_enabled();
        if (!$enabled) {
            return;
        }
        self::dispatch(new after_question_saved($questionid, $formdata, $context), $enabled);
    }

    /**
     * Dispatch a hook, calling each listener separately.
     *
     * manager::dispatch() stops at the first listener that throws, so one broken extension would
     * hide every extension after it. Calling the listeners here means a listener that throws only
     * loses its own items. The hooks are not stoppable, so nothing else in dispatch() applies.
     *
     * @param object $hook
     * @param string[]|null $components only call listeners from these components, null for all
     */
    private static function dispatch(object $hook, ?array $components = null): void {
        $manager = \core\di::get(manager::class);
        $owners = [];
        foreach ($manager->get_callbacks_for_hook(get_class($hook)) as $definition) {
            $owners[$definition['callback']] = $definition['component'];
        }
        foreach ($manager->getListenersForEvent($hook) as $callback) {
            if ($components !== null && !in_array($owners[$callback] ?? '', $components, true)) {
                continue;
            }
            try {
                call_user_func($callback, $hook);
            } catch (\Throwable $e) {
                debugging('qtype_aitext extension listener ' . $callback . ' failed: ' .
                    $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }

    /**
     * Whether the current user can edit the question.
     *
     * @param \stdClass|\question_definition $question
     * @return bool
     */
    private static function can_edit(\stdClass|\question_definition $question): bool {
        try {
            return question_has_capability_on($question, 'edit');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check that the elements are form elements named with the component prefix.
     *
     * @param string $component
     * @param mixed $elements what the callback returned
     * @throws \coding_exception if any element is not valid
     */
    private static function check_element_names(string $component, mixed $elements): void {
        if (!is_array($elements)) {
            throw new \coding_exception('Form element callback must return an array');
        }
        foreach ($elements as $element) {
            if (!$element instanceof \HTML_QuickForm_element) {
                throw new \coding_exception('Form element callback returned something that is not a form element');
            }
            $name = (string) $element->getName();
            if (!str_starts_with($name, $component . '_')) {
                throw new \coding_exception("Form element name '{$name}' must start with '{$component}_'");
            }
        }
    }
}
