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

namespace qtype_aitext\hook;

/**
 * Hook that collects links and form elements other plugins add to AIText questions.
 *
 * The hook is dispatched once for each place in the AIText screens that can show extensions.
 * The place is passed as a tag, so a listener checks get_tag() and only adds items for the
 * places it supports. Dispatch through \qtype_aitext\local\extensions, which checks the
 * capability and leaves out extensions the admin has not enabled.
 *
 * With TAG_DISCOVER there is no question; listeners call register() so the admin setting
 * can list them.
 *
 * Form element callbacks receive the MoodleQuickForm and the question and return the elements
 * to add. Element names must start with the component name and an underscore.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Collect links and form elements other plugins add to AIText questions')]
#[\core\attribute\tags('question', 'qtype_aitext')]
final class collect_extensions {
    /** @var string List the extensions for the admin setting. No question is passed. */
    public const TAG_DISCOVER = 'discover';

    /** @var string Top of the edit form, above the question text. */
    public const TAG_EDITFORM_TOP = 'editform_top';

    /** @var string Response tester section of the edit form. */
    public const TAG_EDITFORM_TESTER = 'editform_responsetester';

    /** @var string Under the question when it is previewed. */
    public const TAG_PREVIEW = 'preview';

    /** @var string[] Display names of the registered extensions, keyed by component. */
    private array $registered = [];

    /** @var \action_link[][] Links keyed by component. */
    private array $links = [];

    /** @var callable[][] Form element callbacks keyed by component. */
    private array $formcallbacks = [];

    /**
     * Constructor.
     *
     * @param string $tag where the items will be shown, one of the TAG_ constants
     * @param \stdClass|\question_definition|null $question the question data on the edit form, the
     *     question_definition in the preview, null for TAG_DISCOVER
     * @param \context|null $context the context of the question
     */
    public function __construct(
        /** @var string where the items will be shown */
        private readonly string $tag,
        /** @var \stdClass|\question_definition|null the question being edited or previewed */
        private readonly \stdClass|\question_definition|null $question = null,
        /** @var \context|null the context of the question */
        private readonly ?\context $context = null,
    ) {
    }

    /**
     * Get the tag for the place being collected.
     *
     * @return string
     */
    public function get_tag(): string {
        return $this->tag;
    }

    /**
     * Whether this dispatch is for the given tag.
     *
     * @param string $tag
     * @return bool
     */
    public function is_tag(string $tag): bool {
        return $this->tag === $tag;
    }

    /**
     * Get the question being edited or previewed.
     *
     * Both types have id, contextid and qtype. Use question_bank::load_question() for more.
     *
     * @return \stdClass|\question_definition|null null for TAG_DISCOVER
     */
    public function get_question(): \stdClass|\question_definition|null {
        return $this->question;
    }

    /**
     * Get the context of the question.
     *
     * @return \context|null
     */
    public function get_context(): ?\context {
        return $this->context;
    }

    /**
     * Register an extension so the admin setting can list it.
     *
     * @param string $component frankenstyle name of the extending plugin
     * @param string $name display name shown in the admin setting
     */
    public function register(string $component, string $name): void {
        $this->registered[self::check_component($component)] = $name;
    }

    /**
     * Add a link.
     *
     * @param string $component frankenstyle name of the extending plugin
     * @param \action_link $link
     */
    public function add_link(string $component, \action_link $link): void {
        $this->links[self::check_component($component)][] = $link;
    }

    /**
     * Add form elements.
     *
     * The callback is called as fn(\MoodleQuickForm $mform, \stdClass $question): array and
     * returns the \HTML_QuickForm_element objects to add, in order. It is not called
     * while the hook is dispatched. The elements are added after the callback returns, so it
     * may call setType() and setDefault() for them, but not addRule() or addHelpButton().
     *
     * @param string $component frankenstyle name of the extending plugin
     * @param callable $callback
     */
    public function add_form_elements(string $component, callable $callback): void {
        $this->formcallbacks[self::check_component($component)][] = $callback;
    }

    /**
     * Get the registered extensions.
     *
     * @return string[] display names keyed by component
     */
    public function get_registered(): array {
        return $this->registered;
    }

    /**
     * Get the collected links.
     *
     * @return \action_link[][] keyed by component
     */
    public function get_links(): array {
        return $this->links;
    }

    /**
     * Get the collected form element callbacks.
     *
     * @return callable[][] keyed by component
     */
    public function get_form_callbacks(): array {
        return $this->formcallbacks;
    }

    /**
     * Check that a component name is a valid frankenstyle name.
     *
     * @param string $component
     * @return string the component
     * @throws \coding_exception if it is not valid
     */
    private static function check_component(string $component): string {
        if ($component === '' || clean_param($component, PARAM_COMPONENT) !== $component) {
            throw new \coding_exception('Invalid component name: ' . $component);
        }
        return $component;
    }
}
