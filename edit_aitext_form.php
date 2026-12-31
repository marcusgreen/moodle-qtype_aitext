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

/**
 * Defines the editing form for the aitext question type.
 *
 * @package    qtype_aitext
 * @subpackage aitext
 * @copyright  2023 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

 /**
  * aitext question type editing form.
  *
  * @author  2023 Marcus Green
  * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
  */
class qtype_aitext_edit_form extends question_edit_form {
    /** @var int number of the sample response that repeat_elements() is cloning. */
    protected $sampleno = 0;

    /**
     * Add aitext specific form fields for editing
     *
     * @param object $mform
     * @return void
     */
    protected function definition_inner($mform) {
        global $PAGE;
        // Get the question ID from the URL or session.
        $questionid = optional_param('id', 0, PARAM_INT);
        /** @var qtype_aitext $qtype */
        $qtype = question_bank::get_qtype('aitext');
        $mform->removeelement('generalfeedback');
        $mform->removeelement('questiontext');
        $mform->addElement(
            'editor',
            'questiontext',
            get_string('questiontext', 'mod_quiz'),
            ['maxlen' => 50, 'rows' => 8, 'size' => 30],
            $this->editoroptions
        );

        // Spelling correction.
        $mform->addElement('checkbox', 'spellcheck', get_string('automatic_spellcheck', 'qtype_aitext'));
        $mform->addHelpButton('spellcheck', 'automatic_spellcheck', 'qtype_aitext');

        // Ai prompt.
        $mform->addElement(
            'textarea',
            'aiprompt',
            get_string('aiprompt', 'qtype_aitext'),
            ['maxlen' => 50, 'rows' => 5, 'size' => 30]
        );
        $mform->setType('aiprompt', PARAM_RAW);
        $mform->setDefault('aiprompt', get_config('qtype_aitext', 'defaultprompt'));
        $mform->addHelpButton('aiprompt', 'aiprompt', 'qtype_aitext');
        $mform->addRule('aiprompt', get_string('aipromptmissing', 'qtype_aitext'), 'required');

        // Expert mode template button (only shown when enable_expertmode setting is enabled).
        if (get_config('qtype_aitext', 'enable_expertmode')) {
            $mform->addElement(
                'button',
                'expertmodetemplatebtn',
                get_string('useexpertmodetemplate', 'qtype_aitext')
            );
        }

        // Markscheme.
        $mform->addElement(
            'textarea',
            'markscheme',
            get_string('markscheme', 'qtype_aitext'),
            ['maxlen' => 50, 'rows' => 6, 'size' => 30]
        );
        $mform->setType('markscheme', PARAM_RAW);
        $mform->setDefault('markscheme', get_config('qtype_aitext', 'defaultmarksscheme'));
        $mform->addHelpButton('markscheme', 'markscheme', 'qtype_aitext');
        if (get_config('qtype_aitext', 'markprompt_required') == 1) {
            $mform->addRule('markscheme', get_string('markschememissing', 'qtype_aitext'), 'required');
        }
        $models = explode(",", get_config('tool_aiconnect', 'model'));
        if (count($models) > 1) {
            $models = array_combine($models, $models);
            $mform->addElement('select', 'model', get_string('model', 'qtype_aitext'), $models);
        } else {
            $mform->addElement('hidden', 'model', $models[0]);
        }
        $mform->setType('model', PARAM_RAW);

        // The question_edit_form that this class extends expects a general feedback field.
        $mform->addElement('html', '<div class="hidden">');
        $mform->addElement(
            'editor',
            'generalfeedback',
            get_string('generalfeedback', 'question'),
            ['rows' => 10],
            $this->editoroptions
        );
        $mform->addElement('html', '</div>');

        // Add repeated sample answer options along with the field for returned responses.
        $mform->addElement('header', 'responsetest', get_string('responsetester', 'qtype_aitext'));
        $mform->addHelpButton('responsetest', 'responsetesthelp', 'qtype_aitext');
        $mform->setExpanded('responsetest');

        $answeroptions = ['maxlen' => 50, 'rows' => 6, 'size' => 30];

        if (get_config('qtype_aitext', 'enable_exemplar')) {
            // The exemplar is saved with the question, and can be evaluated like a sample response
            // to check that the prompt and mark scheme give it full marks.
            $mform->addElement('static', 'exemplarspinner', '', '<div class="col-md-9" id="id_exemplarspinner"></div>');
            $mform->addElement('textarea', 'exemplar', get_string('exemplar', 'qtype_aitext'), $answeroptions);
            $mform->addHelpButton('exemplar', 'exemplar', 'qtype_aitext');
            $mform->addElement(
                'html',
                '<div class="form-group row fitem">'
                    . '<div class="col-md-3 col-form-label d-flex pb-0 pt-0">'
                        . '<label>' . get_string('exemplareval', 'qtype_aitext') . '</label>'
                    . '</div>'
                    . '<div class="col-md-9 form-inline felement">'
                        . '<div id="id_exemplareval" class="form-control w-100" style="min-height:5em; overflow:auto;"></div>'
                    . '</div>'
                . '</div>'
            );
            $mform->addElement('button', 'exemplarbtn', get_string('exemplarevaluate', 'qtype_aitext'));
            $mform->addElement('html', '<hr/>');
        } else {
            // Keep any existing exemplar so saving does not discard it.
            $mform->addElement('hidden', 'exemplar');
        }
        $mform->setType('exemplar', PARAM_RAW);

        if (get_config('qtype_aitext', 'enable_gentestresponses')) {
            // Developer aid: ask the AI to generate a spread of varied-quality test responses
            // and add them to the sample response fields below (nonsense string first). The number
            // box next to the button sets how many responses are created. The JS posts the
            // responses back through the hidden field and no-submit button so the form itself
            // builds the rows; see add_generated_responses().
            $mform->addElement('hidden', 'generatedresponses', '');
            $mform->setType('generatedresponses', PARAM_RAW);
            $gengroup = [
                $mform->createElement(
                    'button',
                    'gentestresponsesbtn',
                    get_string('gentestresponses', 'qtype_aitext'),
                    ['id' => 'id_gentestresponsesbtn']
                ),
                $mform->createElement(
                    'text',
                    'numtestresponses',
                    '',
                    [
                        'id'        => 'id_numtestresponses',
                        'size'      => 2,
                        'maxlength' => 2,
                        'title'     => get_string('numtestresponses', 'qtype_aitext'),
                    ]
                ),
                $mform->createElement(
                    'submit',
                    'gentestresponsesadd',
                    get_string('gentestresponses', 'qtype_aitext'),
                    [
                        'id' => 'id_gentestresponsesadd',
                        // Like the repeat "Delete" buttons: skip client validation so a
                        // form with empty required fields can still add the responses.
                        'data-skip-validation' => 1,
                        'data-no-submit' => 1,
                        'onclick' => 'skipClientValidation = true;',
                    ],
                    false,
                    ['customclassoverride' => 'd-none']
                ),
            ];
            $mform->addGroup($gengroup, 'gentestresponsesgroup', get_string('gentestresponses', 'qtype_aitext'), ' ', false);
            $mform->setType('numtestresponses', PARAM_INT);
            $mform->setDefault('numtestresponses', 4);
            $mform->addHelpButton('gentestresponsesgroup', 'gentestresponses', 'qtype_aitext');
            $mform->addElement(
                'static',
                'gentestresponsesstatus',
                '',
                '<div id="id_gentestresponsesstatus"></div>'
            );
        }

        // Grade every sample response in turn and compare the AI marks with the expected marks.
        // The tolerance is only used for this comparison and is not saved.
        $evalallgroup = [
            $mform->createElement(
                'button',
                'evaluateallbtn',
                get_string('evaluateall', 'qtype_aitext'),
                ['id' => 'id_evaluateallbtn']
            ),
            $mform->createElement(
                'text',
                'evaluatetolerance',
                '',
                [
                    'id'    => 'id_evaluatetolerance',
                    'size'  => 3,
                    'title' => get_string('evaluatetolerance', 'qtype_aitext'),
                ]
            ),
        ];
        $mform->addGroup($evalallgroup, 'evaluateallgroup', get_string('evaluateall', 'qtype_aitext'), ' ', false);
        $mform->setType('evaluatetolerance', PARAM_FLOAT);
        $mform->setDefault('evaluatetolerance', 0.5);
        $mform->addHelpButton('evaluateallgroup', 'evaluateall', 'qtype_aitext');
        $mform->addElement('static', 'evaluateallstatus', '', '<div id="id_evaluateallstatus" aria-live="polite"></div>');

        $evaloptions = ['cols' => 50, 'rows' => 5, 'disabled' => 'disabled' ];
        $repeatarray = [
            $mform->createElement('static', 'spinner', '', '<div class =" col-md-9" id="id_spinner"></div>'),
            // The label is replaced with a numbered one in repeat_elements_fix_clone().
            $mform->createElement('textarea', 'sampleresponses', get_string('sampleresponse', 'qtype_aitext'), $answeroptions),
            $mform->createElement('text', 'expectedmarks', get_string('expectedmark', 'qtype_aitext'), ['size' => 7]),
            // Filled in by suggest_expected_marks() when the response has an {{expected: ...}} annotation.
            $mform->createElement('static', 'expectedmarksuggestion', '', ''),
            // Wrap the evaluation output in the same grid column width as Moodle form items (label + element pattern).
            $mform->createElement(
                'html',
                '<div class="form-group row fitem">'
                    . '<div class="col-md-3 col-form-label d-flex pb-0 pt-0">'
                        . '<label>' . get_string('sampleresponseeval', 'qtype_aitext') . '</label>'
                    . '</div>'
                    . '<div class="col-md-9 form-inline felement">'
                        . '<div id="id_sampleresponseeval" class="form-control w-100" style="min-height:5em; overflow:auto;"></div>'
                    . '</div>'
                . '</div>'
            ),
            // Keep button name/id consistent with JS selectors (sampleresponsebtn_*).
            $mform->createElement('button', 'sampleresponsebtn', get_string('sampleresponseevaluate', 'qtype_aitext')),
            $mform->createElement('submit', 'delete', get_string('deletesample', 'qtype_aitext'), 0),
            $mform->createElement('html', '<hr/>'),
        ];

        $repeateloptions = [];
        $mform->setType('sampleresponses', PARAM_CLEANHTML);
        $mform->setType('expectedmarks', PARAM_RAW_TRIMMED);
        // Element id ampleresponseeval is static HTML; no input expected from user.

        $mform->setType('optionid', PARAM_INT);
        $samplecount = $this->get_sample_count();
        $mform->registerNoSubmitButton('delete');
        $mform->registerNoSubmitButton('gentestresponsesadd');
        // Numbering restarts here; repeat_elements_fix_clone() counts the rows as they are cloned.
        $this->sampleno = 0;
        $this->repeat_elements(
            $repeatarray,
            $samplecount,
            $repeateloptions,
            'option_repeats',
            'option_add_fields',
            1,
            get_string('addsample', 'qtype_aitext'),
            true,
            'delete',
        );

        $mform->setType('option', PARAM_CLEANHTML);

        $mform->addElement('header', 'responseoptions', get_string('responseoptions', 'qtype_aitext'));
        $mform->setExpanded('responseoptions', false);

        $mform->addElement(
            'select',
            'responseformat',
            get_string('responseformat', 'qtype_aitext'),
            $qtype->response_formats()
        );
        $mform->setDefault('responseformat', get_config('qtype_aitext', 'responseformat'));

        $mform->addElement(
            'select',
            'responsefieldlines',
            get_string('responsefieldlines', 'qtype_aitext'),
            $qtype->response_sizes()
        );
        $mform->setDefault('responsefieldlines', $this->get_default_value('responsefieldlines', 10));

        // Create a text box that can be enabled/disabled for max/min word limits options.
        $wordlimitoptions = ['size' => '6', 'maxlength' => '6'];
        $mingrp[] = $mform->createElement('text', 'minwordlimit', '', $wordlimitoptions);
        $mform->setType('minwordlimit', PARAM_INT);
        $mingrp[] = $mform->createElement('checkbox', 'minwordenabled', '', get_string('enable'));
        $mform->setDefault('minwordenabled', 0);
        $mform->addGroup($mingrp, 'mingroup', get_string('minwordlimit', 'qtype_aitext'), ' ', false);
        $mform->addHelpButton('mingroup', 'minwordlimit', 'qtype_aitext');
        $mform->disabledIf('minwordlimit', 'minwordenabled', 'notchecked');

        $maxgrp[] = $mform->createElement('text', 'maxwordlimit', '', $wordlimitoptions);
        $mform->setType('maxwordlimit', PARAM_INT);
        $maxgrp[] = $mform->createElement('checkbox', 'maxwordenabled', '', get_string('enable'));
        $mform->setDefault('maxwordenabled', 0);
        $mform->addGroup($maxgrp, 'maxgroup', get_string('maxwordlimit', 'qtype_aitext'), ' ', false);
        $mform->addHelpButton('maxgroup', 'maxwordlimit', 'qtype_aitext');
        $mform->disabledIf('maxwordlimit', 'maxwordenabled', 'notchecked');

        $mform->addElement('header', 'responsetemplateheader', get_string('responsetemplateheader', 'qtype_aitext'));
        $mform->addElement(
            'editor',
            'responsetemplate',
            get_string('responsetemplate', 'qtype_aitext'),
            ['rows' => 10],
            array_merge($this->editoroptions, ['maxfiles' => 0])
        );
        $mform->addHelpButton('responsetemplate', 'responsetemplate', 'qtype_aitext');

        $mform->addElement('header', 'graderinfoheader', get_string('graderinfoheader', 'qtype_aitext'));
        $mform->setExpanded('graderinfoheader');
        $mform->addElement(
            'editor',
            'graderinfo',
            get_string('graderinfo', 'qtype_aitext'),
            ['rows' => 10],
            $this->editoroptions
        );

        // Load any JS that we need to make things happen, specifically the prompt tester.
        $PAGE->requires->js_call_amd('qtype_aitext/responserun', 'init', [$this->context->id]);

        // Generate-test-responses button handler.
        if (get_config('qtype_aitext', 'enable_gentestresponses')) {
            $PAGE->requires->js_call_amd('qtype_aitext/generatetests', 'init', [$this->context->id]);
        }

        // Initialize expert mode template button.
        $experttemplate = get_config('qtype_aitext', 'prompttemplate');
        if (empty($experttemplate)) {
            $experttemplate = get_string('defaultprompttemplate', 'qtype_aitext');
        }
        $roleprompt = get_config('qtype_aitext', 'roleprompt');
        if (empty($roleprompt)) {
            $roleprompt = get_string('defaultroleprompt', 'qtype_aitext');
        }
        $PAGE->requires->js_call_amd('qtype_aitext/expertmode', 'init', [$experttemplate, $roleprompt]);
    }

    /**
     * Number the sample responses by position.
     *
     * repeat_elements() only clones the rows that have not been deleted, so counting
     * them here keeps the numbers in sequence when a sample is deleted. Its own {no}
     * placeholder uses the row index, which would leave gaps.
     *
     * @param int $i the index of this element.
     * @param HTML_QuickForm_element $elementclone
     * @param array $namecloned array of names
     */
    #[\Override]
    public function repeat_elements_fix_clone($i, $elementclone, &$namecloned) {
        if ($elementclone->getName() === 'sampleresponses') {
            $this->sampleno++;
            $elementclone->setLabel(get_string('sampleresponsenumber', 'qtype_aitext', $this->sampleno));
        }
        parent::repeat_elements_fix_clone($i, $elementclone, $namecloned);
    }

    /**
     * Finish the form once submitted data is known.
     */
    public function definition_after_data() {
        parent::definition_after_data();
        $this->add_generated_responses();
        $this->suggest_expected_marks();
    }

    /**
     * Show the mark suggested in a sample response's {{expected: N/M ...}} annotation
     * below its expected mark field, with a button that copies it into the field.
     *
     * Generated responses carry the mark the AI aimed for. It is only a suggestion:
     * the AI wrote the answer to fit that mark, so comparing its grading against it
     * would be circular. The teacher has to type the mark in for it to be used.
     */
    protected function suggest_expected_marks(): void {
        $mform = $this->_form;
        $repeats = $this->optional_param('option_repeats', $this->get_sample_count(), PARAM_INT);
        for ($i = 0; $i < $repeats; $i++) {
            $name = "expectedmarks[$i]";
            if (!$mform->elementExists($name) || !$mform->elementExists("sampleresponses[$i]")) {
                continue;
            }
            $mark = self::get_suggested_mark((string) $mform->getElementValue("sampleresponses[$i]"));
            if ($mark === null || !$mform->elementExists("expectedmarksuggestion[$i]")) {
                continue;
            }
            $suggestionid = 'id_expectedmarksuggestion_' . $i;
            $mform->getElement($name)->updateAttributes(['aria-describedby' => $suggestionid]);
            $mform->getElement("expectedmarksuggestion[$i]")->setText(
                html_writer::span(
                    get_string('expectedmarksuggested', 'qtype_aitext', $mark),
                    'form-text text-muted',
                    ['id' => $suggestionid]
                )
                . html_writer::tag('button', get_string('expectedmarkuse', 'qtype_aitext'), [
                    'type' => 'button',
                    'class' => 'btn btn-link p-0 ms-2 ml-2',
                    'data-aitext-usemark' => $i,
                    'data-mark' => $mark,
                ])
            );
        }
    }

    /**
     * Get the mark from an {{expected: N/M ...}} annotation at the start of a sample response.
     *
     * @param string $response the sample response
     * @return string|null the mark, or null if there is no annotation
     */
    public static function get_suggested_mark(string $response): ?string {
        if (preg_match('~^\s*\{\{\s*expected\s*:\s*(\d+(?:\.\d+)?)~i', $response, $matches)) {
            return $matches[1];
        }
        return null;
    }

    /**
     * Put AI generated test responses posted back by the generatetests JS into the
     * sample response rows.
     *
     * The JS has already raised option_repeats so there are enough rows; empty rows
     * are filled in order and existing responses are left alone.
     */
    protected function add_generated_responses(): void {
        $mform = $this->_form;
        if (!$mform->elementExists('generatedresponses')) {
            return;
        }
        $raw = $this->optional_param('generatedresponses', '', PARAM_RAW);
        // Never echo the posted responses back, so they are only added once.
        $mform->setConstant('generatedresponses', '');
        if ($raw === '') {
            return;
        }
        $responses = json_decode($raw, true);
        if (!is_array($responses)) {
            return;
        }
        $responses = array_values(array_filter($responses, 'is_string'));
        $repeats = $this->optional_param('option_repeats', 0, PARAM_INT);

        $fill = [];
        $marks = [];
        for ($i = 0; $i < $repeats && count($fill) < count($responses); $i++) {
            $name = "sampleresponses[$i]";
            if ($mform->elementExists($name) && trim((string) $mform->getElementValue($name)) === '') {
                $fill[$i] = $responses[count($fill)];
                // The first response is always the nonsense string, which should score nothing.
                if (count($fill) === 1 && $mform->elementExists("expectedmarks[$i]")) {
                    $marks[$i] = '0';
                }
            }
        }
        if (!$fill) {
            return;
        }
        $mform->setConstants(['sampleresponses' => $fill]);
        if ($marks) {
            $mform->setConstants(['expectedmarks' => $marks]);
        }
        $mform->setExpanded('responsetest');
        $mform->getElement('gentestresponsesstatus')->setValue(
            '<div id="id_gentestresponsesstatus"><span class="text-success">'
            . get_string('gentestresponseswritten', 'qtype_aitext', count($fill))
            . '</span></div>'
        );
    }

    /**
     * retrieved from function get_sampleresponses in class quesitontype
     *
     * @return int count of sample answers
     */
    protected function get_sample_count() {
        if (isset($this->question->id)) {
            if (isset($this->question->options->sampleresponses)) {
                if (count($this->question->options->sampleresponses) > 0) {
                    return count($this->question->options->sampleresponses);
                }
            }
        }
        // Always have one empty sample answer set of fields.
        return 1;
    }

    /**
     * Perform any preprocessing needed on the data passed in
     * before it is used to initialise the form.
     * @param object $question the data being passed to the form.
     * @return object $question the modified data.
     */
    protected function data_preprocessing($question) {

        $question = parent::data_preprocessing($question);

        if (empty($question->options)) {
            return $question;
        }

        $question->responseformat = $question->options->responseformat;
        $question->responsefieldlines = $question->options->responsefieldlines;
        $question->minwordenabled = $question->options->minwordlimit ? 1 : 0;
        $question->minwordlimit = $question->options->minwordlimit;
        $question->maxwordenabled = $question->options->maxwordlimit ? 1 : 0;
        $question->maxwordlimit = $question->options->maxwordlimit;
        $question->aiprompt = $question->options->aiprompt;
        $question->spellcheck = $question->options->spellcheck;
        // Make the count start from 0 like the repeat array elements.
        $question->sampleresponses = [];
        $question->expectedmarks = [];
        foreach ($question->options->sampleresponses as $sampleresponse) {
            $question->sampleresponses[] = $sampleresponse->response;
            $question->expectedmarks[] = isset($sampleresponse->expectedmark) ? (string) (float) $sampleresponse->expectedmark : '';
        }

        $question->responsetemplate = [
            'text' => $question->options->responsetemplate,
            'format' => $question->options->responsetemplateformat,
        ];

        $question->exemplar = $question->options->exemplar ?? '';

        $draftid = file_get_submitted_draft_itemid('graderinfo');
        $question->graderinfo = [];
        $question->graderinfo['text'] = file_prepare_draft_area(
            $draftid,
            $this->context->id,
            'qtype_aitext',
            'graderinfo',
            !empty($question->id) ? (int) $question->id : null,
            $this->fileoptions,
            $question->options->graderinfo
        );
        $question->graderinfo['format'] = $question->options->graderinfoformat;
        $question->graderinfo['itemid'] = $draftid;

        return $question;
    }


    /**
     * Check the question text is valid, specifically that
     * any word limits make sense.
     *
     * @param array $fromform
     * @param array $data
     * @return array
     */
    public function validation($fromform, $data) {
        $errors = parent::validation($fromform, $data);

        if (isset($fromform['minwordenabled'])) {
            if (!is_numeric($fromform['minwordlimit'])) {
                $errors['mingroup'] = get_string('err_numeric', 'form');
            }
            if ($fromform['minwordlimit'] < 0) {
                $errors['mingroup'] = get_string('err_minwordlimitnegative', 'qtype_aitext');
            }
            if (!$fromform['minwordlimit']) {
                $errors['mingroup'] = get_string('err_minwordlimit', 'qtype_aitext');
            }
        }
        if (isset($fromform['maxwordenabled'])) {
            if (!is_numeric($fromform['maxwordlimit'])) {
                $errors['maxgroup'] = get_string('err_numeric', 'form');
            }
            if ($fromform['maxwordlimit'] < 0) {
                $errors['maxgroup'] = get_string('err_maxwordlimitnegative', 'qtype_aitext');
            }
            if (!$fromform['maxwordlimit']) {
                $errors['maxgroup'] = get_string('err_maxwordlimit', 'qtype_aitext');
            }
        }
        foreach ($fromform['expectedmarks'] ?? [] as $key => $mark) {
            $mark = trim((string) $mark);
            if ($mark === '' || trim((string) ($fromform['sampleresponses'][$key] ?? '')) === '') {
                continue;
            }
            if (!is_numeric($mark) || $mark < 0 || $mark > ($fromform['defaultmark'] ?? 0)) {
                $errors["expectedmarks[$key]"] = get_string('err_expectedmark', 'qtype_aitext', $fromform['defaultmark'] ?? 0);
            }
        }

        if (isset($fromform['maxwordenabled']) && isset($fromform['minwordenabled'])) {
            if (
                $fromform['maxwordlimit'] < $fromform['minwordlimit'] &&
                $fromform['maxwordlimit'] > 0 && $fromform['minwordlimit'] > 0
            ) {
                $errors['maxgroup'] = get_string('err_maxminmismatch', 'qtype_aitext');
            }
        }

        return $errors;
    }

    /**
     * Name of this question type
     * @return string
     */
    public function qtype() {
        return 'aitext';
    }
}
