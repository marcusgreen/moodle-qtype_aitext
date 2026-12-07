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
import {
    exception as displayException
} from 'core/notification';


export const init = (contextid) => {

    // Normalize evaluation container IDs by deriving the index from the nearest sampleresponses textarea.
    // Note: The hardcoded HTML div has id="id_sampleresponseeval" (no suffix), repeated for each sample.
    const allResponses = Array.from(document.querySelectorAll("[id^='id_sampleresponses_']"));
    Log.debug('Found ' + allResponses.length + ' sampleresponses textareas');

    allResponses.forEach((responseTextarea) => {
        // Extract the index from the textarea ID (e.g., "id_sampleresponses_0" -> "0").
        const match = responseTextarea.id.match(/_(\d+)$/);
        if (!match) {
            Log.debug('No match for textarea: ' + responseTextarea.id);
            return;
        }
        const idx = match[1];
        Log.debug('Processing textarea index: ' + idx);

        // Find all eval divs with the base id.
        const allEvals = Array.from(document.querySelectorAll('[id="id_sampleresponseeval"]'));
        Log.debug('Found ' + allEvals.length + ' eval divs with base id');

        // Find the nearest following eval div (should be in the same repeated group).
        let evalEl = null;
        for (const candidate of allEvals) {
            // eslint-disable-next-line no-bitwise
            if (responseTextarea.compareDocumentPosition(candidate) & Node.DOCUMENT_POSITION_FOLLOWING) {
                evalEl = candidate;
                Log.debug('Found matching eval div for index ' + idx);
                break;
            }
        }

        if (evalEl) {
            const newId = 'id_responseeval_' + idx;
            Log.debug('Renaming eval div to: ' + newId);
            evalEl.id = newId;
        } else {
            Log.debug('No eval div found for index ' + idx);
        }
    });
    const elementcount = document.querySelectorAll("[id^='id_sampleresponsebtn_']");
    for (let i = 0; i < elementcount.length; i++) {
        clickSetup(contextid, {
            button: '#id_sampleresponsebtn_' + i,
            response: '#id_sampleresponses_' + i,
            output: '#id_responseeval_' + i,
            spinner: '#fitem_id_spinner_' + i + ' #id_spinner',
        }, false);
    }

    // The exemplar is only on the form when the enable_exemplar setting is on.
    if (document.querySelector('#id_exemplarbtn')) {
        clickSetup(contextid, {
            button: '#id_exemplarbtn',
            response: '#id_exemplar',
            output: '#id_exemplareval',
            spinner: '#id_exemplarspinner',
        }, true);
    }

};

/**
 * Configure the click handler that sends one response to the AI and shows the evaluation.
 *
 * @param {number} contextid
 * @param {object} Selectors The button, response, output and spinner selectors.
 * @param {boolean} isExemplar Whether to warn when the response scores below full marks.
 */
function clickSetup(contextid, Selectors, isExemplar) {
    // Set up strings
    var strings = {};
    get_strings([{
            "key": "responsetester",
            "component": 'qtype_aitext'
        },
            {
            "key": isExemplar ? "exemplarempty" : "sampleresponseempty",
            "component": 'qtype_aitext'
        },
        {
            "key": "loading",
            "component": 'moodle'
        },

    ]).done(function(s) {
        var i = 0;
        strings.responsetester = s[i++];
        strings.sampleresponseempty = s[i++];
        strings.loading = s[i++];
    });
    document.querySelector(Selectors.button).addEventListener('click', () => {
        const sampleresponse = document.querySelector(Selectors.response);
        const sampleresponseeval = document.querySelector(Selectors.output);
        const spinner = document.querySelector(Selectors.spinner);

        const aiprompt = document.getElementById('id_aiprompt');
        const marksscheme = document.getElementById('id_markscheme');
        const defaultmark = document.getElementById('id_defaultmark');
        // Include current question text for AI grading if referenced in prompt.
        const questiontextElem = document.getElementById('id_questiontext');
        const questiontext = questiontextElem ? questiontextElem.value : '';
        // The model chosen for the question, a select or a hidden field depending on the backend.
        const modelElem = document.getElementById('id_model');
        const model = modelElem ? modelElem.value : '';

        if (sampleresponse.value === "" || aiprompt.value === "") {
            Notify.alert(strings.responsetester, strings.sampleresponseempty);
            return;
        }
        // Clear any previous evaluation, including an exemplar warning.
        sampleresponseeval.innerHTML = '';
        // Put  spinner in place.
        spinner.innerHTML = '<span class="loading-icon icon-no-margin">';
        spinner.innerHTML += ' <i class="fa fa-spinner fa-spin fa-3x fa-fw"" title="' + strings.loading +
            '" role="img" aria-label="' + strings.loading + '"></i>';
        spinner.innerHTML += '</span>';

        spinner.classList.remove('hide');
        Ajax.call([{
            methodname: 'qtype_aitext_fetch_ai_grade',
            args: {
                response: sampleresponse.value,
                defaultmark: defaultmark.value,
                prompt: aiprompt.value,
                marksscheme: marksscheme.value,
                questiontext: questiontext,
                contextid: contextid,
                model: model
            },
            async: false
        }])[0].then(function(airesponse) {
            Log.debug(airesponse);
            if (airesponse.feedback) {
                // Render HTML so tags are not escaped.
                sampleresponseeval.innerHTML = airesponse.feedback +
                    ' (GRADE: ' + airesponse.marks + '/' + defaultmark.value + ')';
            }
            spinner.classList.add('hide');
            if (isExemplar) {
                return warnBelowFullMarks(sampleresponseeval, airesponse.marks, defaultmark.value);
            }
            return true;
        }).fail(error => {
            displayException(error);
            spinner.innerHTML = '';
            sampleresponseeval.innerHTML = '';
        });

    }); // End of click.

}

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
