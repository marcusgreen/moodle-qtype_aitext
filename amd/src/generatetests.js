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
 * Ask the AI to generate a spread of varied-quality test responses and add
 * them to the repeated sample response fields, nonsense string first. The
 * responses are posted back with a no-submit button so the form builds the rows.
 *
 * @module     qtype_aitext/generatetests
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {get_strings} from 'core/str';
import Ajax from 'core/ajax';
import Notify from 'core/notification';
import Log from 'core/log';
import {exception as displayException} from 'core/notification';

export const init = (contextid) => {
    const btn = document.getElementById('id_gentestresponsesbtn');
    if (!btn) {
        return;
    }
    const status = document.getElementById('id_gentestresponsesstatus');

    const strings = {};
    get_strings([
        {key: 'responsetester', component: 'qtype_aitext'},
        {key: 'gentestresponsesempty', component: 'qtype_aitext'},
        {key: 'loading', component: 'moodle'},
    ]).then(function(s) {
        strings.responsetester = s[0];
        strings.gentestresponsesempty = s[1];
        strings.loading = s[2];
        return true;
    }).catch(displayException);

    btn.addEventListener('click', () => {
        const questiontextElem = document.getElementById('id_questiontext');
        const questiontext = questiontextElem ? questiontextElem.value : '';
        const aiprompt = document.getElementById('id_aiprompt');
        const marksscheme = document.getElementById('id_markscheme');
        const defaultmark = document.getElementById('id_defaultmark');
        const numbox = document.getElementById('id_numtestresponses');
        let numresponses = numbox ? parseInt(numbox.value, 10) : 4;
        if (!numresponses || numresponses < 1) {
            numresponses = 4;
        }

        // Editor markup such as <p>&nbsp;</p> counts as empty question text.
        const plainquestion = new DOMParser().parseFromString(questiontext, 'text/html').body.textContent.trim();
        if (!aiprompt || aiprompt.value.trim() === '' || plainquestion === '') {
            Notify.alert(strings.responsetester, strings.gentestresponsesempty);
            return;
        }

        if (status) {
            status.innerHTML = '<span class="loading-icon icon-no-margin">' +
                '<i class="fa fa-spinner fa-spin fa-2x fa-fw" title="' + strings.loading +
                '" role="img" aria-label="' + strings.loading + '"></i></span>';
        }

        Ajax.call([{
            methodname: 'qtype_aitext_generate_test_responses',
            args: {
                questiontext: questiontext,
                prompt: aiprompt.value,
                marksscheme: marksscheme ? marksscheme.value : '',
                defaultmark: defaultmark ? defaultmark.value : 0,
                contextid: contextid,
                numresponses: numresponses,
            },
        }])[0].then(function(response) {
            Log.debug(response);
            const responses = response.responses || [];
            if (response.status && responses.length) {
                // The page reloads with the new rows and its own status message.
                addResponses(responses);
                return true;
            }
            if (status) {
                const cls = response.status ? 'text-success' : 'text-danger';
                status.innerHTML = '<span class="' + cls + '">' + response.message + '</span>';
            }
            return true;
        }).catch(error => {
            if (status) {
                status.innerHTML = '';
            }
            displayException(error);
        });
    });
};

/**
 * Post the generated responses (nonsense string first) back to the form, which
 * puts them in the sample-response rows.
 *
 * Empty rows are filled first and existing responses are left alone, so the row
 * count is only raised by the number of responses that will not fit.
 *
 * @param {string[]} responses the generated response bodies
 */
const addResponses = (responses) => {
    const empty = Array.from(document.querySelectorAll('textarea[name^="sampleresponses["]'))
        .filter((el) => el.value.trim() === '').length;
    const counter = document.querySelector('input[name="option_repeats"]');
    const hidden = document.querySelector('input[name="generatedresponses"]');
    const submit = document.getElementById('id_gentestresponsesadd');
    if (!counter || !hidden || !submit) {
        Log.debug('generatetests: form elements for adding responses not found');
        return;
    }
    counter.value = parseInt(counter.value, 10) + Math.max(0, responses.length - empty);
    hidden.value = JSON.stringify(responses);
    // Come back to the generate button rather than the top of the page.
    submit.form.action = submit.form.action.split('#')[0] + '#fgroup_id_gentestresponsesgroup';
    submit.click();
};
