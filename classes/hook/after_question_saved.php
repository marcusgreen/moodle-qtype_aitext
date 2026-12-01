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
 * Hook dispatched after an AIText question and its options have been saved.
 *
 * Extensions that added form elements through collect_extensions save their own fields here.
 * AIText does not store extension fields. Each extension should only read the form fields that
 * start with its own component name.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('AIText question saved, so extensions can save the form fields they added')]
#[\core\attribute\tags('question', 'qtype_aitext')]
final class after_question_saved {
    /**
     * Constructor.
     *
     * @param int $questionid id of the saved question (a new version has a new id)
     * @param \stdClass $formdata data submitted by the edit form
     * @param \context|null $context the context of the question
     */
    public function __construct(
        /** @var int id of the saved question */
        private readonly int $questionid,
        /** @var \stdClass data submitted by the edit form */
        private readonly \stdClass $formdata,
        /** @var \context|null the context of the question */
        private readonly ?\context $context = null,
    ) {
    }

    /**
     * Get the id of the saved question.
     *
     * @return int
     */
    public function get_questionid(): int {
        return $this->questionid;
    }

    /**
     * Get the data submitted by the edit form.
     *
     * @return \stdClass
     */
    public function get_formdata(): \stdClass {
        return $this->formdata;
    }

    /**
     * Get the context of the question.
     *
     * @return \context|null
     */
    public function get_context(): ?\context {
        return $this->context;
    }
}
