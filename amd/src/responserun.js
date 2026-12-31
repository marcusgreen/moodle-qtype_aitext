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
 * Take the sample response and make an AJAX request to the LLM.
 *
 * @module     qtype_aitext/responserun
 * @copyright  2024 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    get_string,
    get_strings
} from 'core/str';
import Ajax from 'core/ajax';
import Notify from 'core/notification';
import Log from 'core/log';
import {addIconToContainer} from 'core/loadingicon';
import {exception as displayException} from 'core/notification';

/**
 * Give the raw evaluation div for a row a unique id derived from its index.
 *
 * The repeated HTML element hardcodes id="id_sampleresponseeval" (no suffix),
 * so it is duplicated for every sample. Rename by the nearest following div.
 *
 * @param {number|string} idx the row index
 */
export const renameEvalDiv = (idx) => {
    const textarea = document.getElementById('id_sampleresponses_' + idx);
    if (!textarea) {
        return;
    }
    const evals = Array.from(document.querySelectorAll('[id="id_sampleresponseeval"]'));
    for (const candidate of evals) {
        const position = textarea.compareDocumentPosition(candidate);
        // eslint-disable-next-line no-bitwise
        if (position & Node.DOCUMENT_POSITION_FOLLOWING) {
            candidate.id = 'id_responseeval_' + idx;
            return;
        }
    }
};

/**
 * Get the value of a form field, or an empty string if it is not on the form.
 *
 * @param {string} id the element id
 * @return {string}
 */
const fieldValue = (id) => {
    const element = document.getElementById(id);
    return element ? element.value : '';
};

/**
 * Ask the AI to grade one response using the prompt and marking scheme currently in the form.
 *
 * @param {number} contextid
 * @param {string} responsevalue the response, which may start with a {{purpose}} annotation
 * @return {Promise} resolved with the feedback and marks
 */
const requestGrade = (contextid, responsevalue) => {
    // Strip the {{purpose}} annotation so only the real answer is graded.
    const responsetext = responsevalue.replace(/\{\{[^}]*\}\}/g, '').replace(/^\s+/, '');
    return Ajax.call([{
        methodname: 'qtype_aitext_fetch_ai_grade',
        args: {
            response: responsetext,
            defaultmark: fieldValue('id_defaultmark'),
            prompt: fieldValue('id_aiprompt'),
            marksscheme: fieldValue('id_markscheme'),
            // Include current question text for AI grading if referenced in prompt.
            questiontext: fieldValue('id_questiontext'),
            contextid: contextid
        },
    }])[0];
};

/**
 * Show the AI feedback and grade in an evaluation container.
 *
 * @param {HTMLElement} output The evaluation container.
 * @param {object} airesponse The feedback and marks from the AI.
 */
const showFeedback = (output, airesponse) => {
    if (airesponse.feedback) {
        // Render HTML so tags are not escaped.
        output.innerHTML = airesponse.feedback +
            ' (GRADE: ' + airesponse.marks + '/' + fieldValue('id_defaultmark') + ')';
    }
};

/**
 * Get the expected mark entered for a sample response row.
 *
 * @param {number|string} idx the row index
 * @return {number|null} the mark, or null if none was entered
 */
const getExpectedMark = (idx) => {
    const value = fieldValue('id_expectedmarks_' + idx).trim();
    const mark = parseFloat(value);
    return value === '' || isNaN(mark) ? null : mark;
};

/**
 * Get the tolerance for comparing AI marks with expected marks.
 *
 * @return {number}
 */
const getTolerance = () => {
    const tolerance = parseFloat(fieldValue('id_evaluatetolerance'));
    return isNaN(tolerance) || tolerance < 0 ? 0 : tolerance;
};

/**
 * Round a mark for display.
 *
 * @param {number} mark
 * @return {number}
 */
const roundMark = (mark) => Math.round(mark * 100) / 100;

/**
 * Add the comparison between the expected mark and the AI mark below an evaluation.
 *
 * @param {HTMLElement} output The evaluation container.
 * @param {number} expected The expected mark.
 * @param {number} actual The AI mark.
 * @return {Promise}
 */
const showComparison = (output, expected, actual) => {
    const difference = roundMark(actual - expected);
    return get_string('expectedmarkcompare', 'qtype_aitext', {
        expected: roundMark(expected),
        actual: roundMark(actual),
        difference: difference > 0 ? '+' + difference : difference,
    }).then(message => {
        const note = document.createElement('div');
        const within = Math.abs(actual - expected) <= getTolerance() + 1e-9;
        note.className = 'alert mt-2 mb-0 py-1 ' + (within ? 'alert-success' : 'alert-warning');
        note.textContent = message;
        output.appendChild(note);
        return true;
    });
};

/**
 * Attach the click handler that sends one response to the AI and shows the evaluation.
 *
 * Safe to call more than once for a button; the handler is only bound once.
 *
 * @param {number} contextid
 * @param {object} selectors The button, response, output and spinner elements' getters.
 * @param {boolean} isExemplar Whether to warn when the response scores below full marks.
 */
const bindEvaluate = (contextid, selectors, isExemplar) => {
    const btn = selectors.button();
    if (!btn || btn.dataset.aitextBound) {
        return;
    }
    btn.dataset.aitextBound = '1';

    const strings = {};
    get_strings([
        {key: 'responsetester', component: 'qtype_aitext'},
        {key: isExemplar ? 'exemplarempty' : 'sampleresponseempty', component: 'qtype_aitext'},
    ]).then(function(s) {
        strings.responsetester = s[0];
        strings.responseempty = s[1];
        return true;
    }).catch(displayException);

    btn.addEventListener('click', () => {
        const sampleresponse = selectors.response();
        const sampleresponseeval = selectors.output();
        const spinner = selectors.spinner();

        if (sampleresponse.value === "" || fieldValue('id_aiprompt') === "") {
            Notify.alert(strings.responsetester, strings.responseempty);
            return;
        }
        // Clear any previous evaluation, including an exemplar warning.
        sampleresponseeval.innerHTML = '';
        // Put spinner in place.
        if (spinner) {
            spinner.innerHTML = '';
            addIconToContainer(spinner)
                .then((icon) => icon.find('.icon').addClass('iconsize-big'))
                .catch(displayException);
            spinner.classList.remove('hide');
        }

        requestGrade(contextid, sampleresponse.value).then(function(airesponse) {
            Log.debug(airesponse);
            showFeedback(sampleresponseeval, airesponse);
            if (spinner) {
                spinner.classList.add('hide');
            }
            if (isExemplar) {
                return warnBelowFullMarks(sampleresponseeval, airesponse.marks, fieldValue('id_defaultmark'));
            }
            const expected = selectors.expected ? selectors.expected() : null;
            const actual = parseFloat(airesponse.marks);
            if (expected !== null && !isNaN(actual)) {
                return showComparison(sampleresponseeval, expected, actual);
            }
            return true;
        }).catch(error => {
            displayException(error);
            if (spinner) {
                spinner.innerHTML = '';
            }
            sampleresponseeval.innerHTML = '';
        });
    });
};

/**
 * Attach the "evaluate sample response" click handler to a single row.
 *
 * Safe to call more than once for a row; the handler is only bound once.
 *
 * @param {number} contextid
 * @param {number|string} idx the row index
 */
const setupSampleButton = (contextid, idx) => {
    bindEvaluate(contextid, {
        button: () => document.getElementById('id_sampleresponsebtn_' + idx),
        response: () => document.getElementById('id_sampleresponses_' + idx),
        output: () => document.getElementById('id_responseeval_' + idx),
        expected: () => getExpectedMark(idx),
        spinner: () => {
            const spinnerOuter = document.querySelector('#fitem_id_spinner_' + idx);
            return spinnerOuter ? spinnerOuter.querySelector('#id_spinner') : null;
        },
    }, false);
};

/**
 * Add a warning to the evaluation when the exemplar scores below full marks.
 *
 * @param {HTMLElement} output The evaluation container.
 * @param {number|string} marks The marks the AI gave.
 * @param {number|string} max The question's default mark.
 * @return {Promise|boolean}
 */
function warnBelowFullMarks(output, marks, max) {
    const awarded = parseFloat(marks);
    const maximum = parseFloat(max);
    if (isNaN(awarded) || isNaN(maximum) || awarded >= maximum) {
        return true;
    }
    return get_string('exemplarbelowfull', 'qtype_aitext', {marks: awarded, max: maximum}).then(message => {
        const warning = document.createElement('div');
        warning.className = 'alert alert-warning mt-2 mb-0';
        warning.textContent = message;
        output.appendChild(warning);
        return true;
    });
}

/**
 * Grade every sample response in turn, then summarise how the AI marks compare with the expected marks.
 *
 * @param {number} contextid
 * @param {HTMLElement} button The Evaluate all button, disabled while grading runs.
 * @param {HTMLElement} status The container for progress and the summary.
 */
const evaluateAll = async(contextid, button, status) => {
    const rows = Array.from(document.querySelectorAll("textarea[id^='id_sampleresponses_']"))
        .map((textarea) => ({idx: (textarea.id.match(/_(\d+)$/) || [])[1], text: textarea.value}))
        .filter((row) => row.idx !== undefined && row.text.trim() !== '');
    if (fieldValue('id_aiprompt').trim() === '') {
        const s = await get_strings([
            {key: 'responsetester', component: 'qtype_aitext'},
            {key: 'sampleresponseempty', component: 'qtype_aitext'},
        ]);
        Notify.alert(s[0], s[1]);
        return;
    }
    if (!rows.length) {
        status.textContent = await get_string('evaluateallnone', 'qtype_aitext');
        return;
    }

    const tolerance = getTolerance();
    const compared = [];
    button.disabled = true;
    try {
        for (let n = 0; n < rows.length; n++) {
            const row = rows[n];
            status.textContent = await get_string('evaluateallprogress', 'qtype_aitext', {current: n + 1, total: rows.length});
            const output = document.getElementById('id_responseeval_' + row.idx);
            if (output) {
                output.innerHTML = '';
            }
            const airesponse = await requestGrade(contextid, row.text);
            Log.debug(airesponse);
            if (output) {
                showFeedback(output, airesponse);
            }
            const expected = getExpectedMark(row.idx);
            const actual = parseFloat(airesponse.marks);
            if (expected !== null && !isNaN(actual)) {
                compared.push({row: Number(row.idx) + 1, difference: Math.abs(actual - expected)});
                if (output) {
                    await showComparison(output, expected, actual);
                }
            }
        }
    } catch (error) {
        status.textContent = '';
        displayException(error);
        return;
    } finally {
        button.disabled = false;
    }

    if (!compared.length) {
        status.textContent = await get_string('evaluateallnoexpected', 'qtype_aitext', rows.length);
        return;
    }
    const largest = compared.reduce((max, item) => (item.difference > max.difference ? item : max));
    const matches = compared.filter((item) => item.difference <= tolerance + 1e-9).length;
    const mean = compared.reduce((sum, item) => sum + item.difference, 0) / compared.length;
    const summary = document.createElement('div');
    summary.className = 'alert ' + (matches === compared.length ? 'alert-success' : 'alert-warning');
    summary.textContent = await get_string('evaluateallsummary', 'qtype_aitext', {
        tolerance: tolerance,
        matches: matches,
        total: compared.length,
    });
    // Only describe the differences when at least one AI mark differs from the expected mark.
    if (roundMark(largest.difference) > 0) {
        summary.textContent += ' ' + await get_string('evaluateallsummarydiff', 'qtype_aitext', {
            mean: roundMark(mean),
            largest: roundMark(largest.difference),
            largestrow: largest.row,
        });
    }
    status.textContent = '';
    status.appendChild(summary);
};

/**
 * Copy a suggested expected mark into its field when its "Use" button is clicked.
 */
const setupUseMarkButtons = () => {
    document.addEventListener('click', (e) => {
        const button = e.target.closest('[data-aitext-usemark]');
        if (!button) {
            return;
        }
        const field = document.getElementById('id_expectedmarks_' + button.dataset.aitextUsemark);
        if (field) {
            field.value = button.dataset.mark;
            field.dispatchEvent(new Event('change', {bubbles: true}));
            field.focus();
        }
    });
};

export const init = (contextid) => {
    setupUseMarkButtons();

    const textareas = Array.from(document.querySelectorAll("[id^='id_sampleresponses_']"));
    Log.debug('Found ' + textareas.length + ' sampleresponses textareas');

    textareas.forEach((textarea) => {
        const match = textarea.id.match(/_(\d+)$/);
        if (match) {
            renameEvalDiv(match[1]);
        }
    });

    const buttons = Array.from(document.querySelectorAll("[id^='id_sampleresponsebtn_']"));
    buttons.forEach((btn) => {
        const match = btn.id.match(/_(\d+)$/);
        if (match) {
            setupSampleButton(contextid, match[1]);
        }
    });

    const evaluateAllButton = document.getElementById('id_evaluateallbtn');
    const evaluateAllStatus = document.getElementById('id_evaluateallstatus');
    if (evaluateAllButton && evaluateAllStatus) {
        evaluateAllButton.addEventListener('click', () => evaluateAll(contextid, evaluateAllButton, evaluateAllStatus));
    }

    // The exemplar is only on the form when the enable_exemplar setting is on.
    bindEvaluate(contextid, {
        button: () => document.getElementById('id_exemplarbtn'),
        response: () => document.getElementById('id_exemplar'),
        output: () => document.getElementById('id_exemplareval'),
        spinner: () => document.getElementById('id_exemplarspinner'),
    }, true);
};
