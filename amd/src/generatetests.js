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

import Ajax from 'core/ajax';
import Log from 'core/log';
import {addIconToContainer} from 'core/loadingicon';
import {exception as displayException} from 'core/notification';

export const init = (contextid) => {
    const btn = document.getElementById('id_gentestresponsesbtn');
    if (!btn) {
        return;
    }
    const status = document.getElementById('id_gentestresponsesstatus');

    btn.addEventListener('click', () => {
        // The server clamps the count and rejects empty question text or prompt.
        const numresponses = parseInt(document.getElementById('id_numtestresponses').value, 10) || 4;

        status.innerHTML = '';
        addIconToContainer(status)
            .then((icon) => icon.find('.icon').addClass('iconsize-medium'))
            .catch(displayException);

        Ajax.call([{
            methodname: 'qtype_aitext_generate_test_responses',
            args: {
                questiontext: document.getElementById('id_questiontext').value,
                prompt: document.getElementById('id_aiprompt').value,
                marksscheme: document.getElementById('id_markscheme').value,
                defaultmark: document.getElementById('id_defaultmark').value,
                contextid: contextid,
                numresponses: numresponses,
            },
        }])[0].then((response) => {
            Log.debug(response);
            if (response.status) {
                // The page reloads with the new rows and its own status message.
                addResponses(response.responses);
            } else {
                status.innerHTML = '<span class="text-danger">' + response.message + '</span>';
            }
            return true;
        }).catch((error) => {
            status.innerHTML = '';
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
