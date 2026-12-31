### Moodle AIText question type

## Unreleased

Each sample response in the Response Tester can now have an expected mark, saved with the question and included in backups and Moodle XML exports. An "Evaluate all" button grades every sample response in turn and compares the AI marks with the expected marks, showing how many were within the tolerance set next to the button, the average difference and the largest difference. Generated sample responses show the mark the AI aimed for as a suggestion in the expected mark field, which the teacher types in if they agree; the nonsense string gets an expected mark of 0.

Sample responses in the Response Tester are numbered (Sample response 1, Sample response 2, and so on). The numbers stay in sequence when a sample is deleted. Fixed the Evaluate buttons not working after a sample response was deleted.

## Release 2.3.0 Dec 2026

A "Generate sample responses" button in the Response Tester asks the AI for a spread of sample responses, from excellent down to weak, based on the question text, AI prompt and mark scheme, and adds them to the sample response fields. The first is always a random nonsense string so the marking guide can be checked against garbage input. The number box next to the button sets how many are created (up to 20). Existing sample responses are kept, and generation works even when every sample response has been deleted. The admin setting "Enable generate sample responses" (off by default) controls whether the button is shown.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/109

With the Tool AI System (tool_aiconnect) backend, the model selected on a question is now used for its requests. Previously it was saved but ignored, and every request used the first model in the tool_aiconnect settings.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/107

## Release 2.2.0 Dec 2026

Teachers can now add an exemplar response to each question. It is used by "Fill in correct responses" when previewing, and shown to students as the right answer when the quiz review options include "Right answer". The exemplar can be evaluated in the Response Tester like a sample response, and a warning is shown if it scores below full marks, so teachers can check that the AI prompt and mark scheme reward it.

An exemplar response that scores full marks may not always do so, for example if the AI model used for evaluation is changed. Evaluate the exemplar again after changing the model, prompt or mark scheme. The admin setting "Enable exemplar response" (on by default) hides the field when off; existing exemplars are kept but not used.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/105

Student answers are converted to plain text consistently before being sent to the AI, and spellcheck output now displays answer text safely. Thanks to Paola Maneggia and the ByCS team.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/86

Fixed responses being dropped from the AI prompt with libxml2 2.14+. Thanks to Paola Maneggia.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/102

Added examples/examples.xml with ten tagged example questions.

## Release 2.1.2 Oct 2026

Answers submitted from the Moodle App now include their format, so line breaks are kept when the answer is displayed. Previously the format was dropped, which also caused an "Undefined array key answerformat" warning.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/98

Fixed "Call to undefined method response_generate_text::get_model_used()" when grading with the Moodle core AI subsystem on Moodle 4.5. The method only exists from Moodle 5.0, so on 4.5 the [[model]] disclaimer placeholder falls back to the configured model.
https://github.com/marcusgreen/moodle-qtype_aitext/issues/96

CI now also tests against Moodle 4.5 (MOODLE_405_STABLE, PHP 8.1, PostgreSQL), with tests fixed to pass there. Thanks to daniel221722 for reporting the 4.5 issue behind both of these changes.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/97

The student's answer shown in the "Edit spellcheck" dialog is now escaped, so markup in an answer can no longer run in the grader's browser. Thanks to Peter Mayer and the ByCS team.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/94

Fixed the default JSON prompt, which had a missing quote that caused AI responses to fail to decode, leaving questions in "Requires grading". Thanks to Adam Jenkins.
https://github.com/marcusgreen/moodle-qtype_aitext/pull/93

The AI disclaimer is now translated into the user's current language.
https://github.com/marcusgreen/moodle-qtype_aitext/issues/72

Moodle XML exports now record the AIText plugin version. Thanks to Norbert Forster for the suggestion.

The Response Tester is now expanded and Response options collapsed by default on the editing form.

Added examples/imageinterpretation.xml with eight image interpretation questions.

The live AI request test now calls a real provider when an API key is configured, and is skipped otherwise.

## Release 2.1.1 Oct 2026

Now supports Moodle 5.3 (tested against MOODLE_503_STABLE).

Fixed the default marking scheme value preventing a new question from being saved.
https://github.com/marcusgreen/moodle-qtype_aitext/issues/88

The grade fraction returned by the AI is now clamped between 0 and 1, so an out-of-range score can no longer produce invalid grades.
https://github.com/marcusgreen/moodle-qtype_aitext/issues/90

Importing aitext questions from XML without sample responses no longer produces PHP warnings. Thanks to Pekka-Ilmari for reporting.
https://github.com/marcusgreen/moodle-qtype_aitext/issues/85

The dependency on the companion behaviours (qbehaviour_immediate_for_aitext and qbehaviour_deferred_for_aitext) is no longer pinned to an exact version, so the behaviours can be updated independently.

Restore tests no longer depend on mod_qbank.
https://github.com/marcusgreen/moodle-qtype_aitext/issues/69

Thanks to Richard Aljaste for the fixes for #88 and #90, and to Paola Maneggia and the ByCS team for CI improvements.

## Release 2.1.0 Aug 2026

This is a significant release. Grading now runs through dedicated companion question behaviours (`qbehaviour_immediate_for_aitext` and `qbehaviour_deferred_for_aitext`) instead of overriding core behaviours. This makes AIText grading more predictable and keeps it isolated from other question types. Existing quiz attempts that used the legacy `interactivecountback` behaviour are automatically migrated on upgrade; other question types' attempts are left untouched.

AI-generated feedback can now be shown to, and used as a reference by, a human grader when marking a response manually.

The spellchecking feature has been reworked and moved into its own separate area of the form. Spellchecking no longer fails to initialise when the response string is empty.

Grading no longer fails outright when the configured AI tools are unavailable — the attempt degrades gracefully instead of erroring.

Fixed sample responses accumulating duplicates each time a question was saved.

Fixed an incorrect bitmask check in `responserun.js` that affected eval-div matching.

Added test fixtures (small English, Maths, Biology and ICT quizzes).

Thanks to Paola Maneggia and the ByCS team for the behaviour rework improvements, extensive testing and positive feedback.

The disclaimer setting can now include a `{{model}}` placeholder, replaced with the AI model that generated the feedback across all supported backends.

Thanks to Richard Aljaste for a fix to an issue with translating the disclaimer language https://github.com/marcusgreen/moodle-qtype_aitext/pull/73

Thanks to Jonathan Champ for testing.

Thanks to Marina Glancy for MDLShield which scans moodle plugins for security issues.

## Release 2.03 Jul 2026

Sample responses are now XML-escaped on export. Any &, < or > in the sample response text previously produced invalid XML that failed to re-import.

Sample responses are deleted when the question they belong to is deleted, rather than being left orphaned in the database.

The AI prompt shown by the "Show prompt" button when previewing a question is now sanitized before output. The renderer previously inserted the raw prompt straight into the page HTML, so script tags, event handlers or javascript: URLs held in the prompt would execute in the previewer's browser. It is now passed through format_text() with cleaning enabled, which strips those while leaving safe markup intact. Thanks to Paola Maneggia for feedback on this release and much other work.

## Release 2.02 Apr 2026

Huge thanks to Philipp Memmel and the team at ByCS who have contributed a transformative amount of code and testing to the plugin.

New prompt template system with configurable structured templates using placeholders ({{role}}, {{questiontext}}, {{aiprompt}}, {{markscheme}}, {{response}}, {{language}}). The central template is defined in settings and applied consistently across all AI calls.

Improved MathJax / LaTeX rendering: mathematical expressions in AI feedback are now correctly displayed when the response contains LaTeX notation.

Improved robustness of AI completion against unusual or adversarial student inputs that could previously disrupt prompt formatting.

Fixed the prompt tester in the question editing form so that the loading spinner is removed when an error occurs, preventing the UI from appearing stuck.

### Release 1.01 Dec 2025

When editing a question the Sample response evaluation will now render any HTML
rather than showing raw tags.

The "Information for Graders" field towards the end of the question editing form was silently discarding anything added to it. It now saves that information and will appear when manually grading a question.

Thanks to Norbert Forster for reporting that issue in
https://github.com/marcusgreen/moodle-qtype_aitext/issues/51
and thanks to to Thomas Schoenlein for the code to fix this.

Thanks to Philipp Memmel for multiple commits to improve parsing and sanitising of LLM responses and for constant support and feedback with the development of the plugin.

Thanks to Michael Hughes for a fix to the handling of the Tiny MCE Editor.

Thanks to Mathieu Pelletier for a fix which addresses three reported issues
https://github.com/marcusgreen/moodle-qtype_aitext/pull/47
https://github.com/marcusgreen/moodle-qtype_aitext/issues/8
https://github.com/marcusgreen/moodle-qtype_aitext/issues/46

### Release 1.00 of the Moodle AIText question type Oct 2025
Confirmed compatibility with Moodle 5.1 by running automated tests
Fixed behat test that was broken by a change of case in a string

### Release 0.05 of the Moodle AIText question type Sep 2025

Removed the code that was trimming any extraneious curly braces.
This particularly broke any programming code.
Deal with divide by zero scenario in grade_response.

#### Feature:

##### Question text slug

If the slug [[questiontext]] is added to the prompt, the text of the question will be interpolated into the prompt. So if the questiontext is

"Describe an elephant"

The prompt could be

Does this answer the question "[[questiontext]]

##### Per question response translation

Thanks to Adam Jenkins for this idea (and many others).  If a language string is included, e.g. [[language=js]] it will be converted to the string "translate the feedback to the language jp". If the prompt contains [[language=""]] no language translation string will be included. See
https://github.com/marcusgreen/moodle-qtype_aitext/issues/20

### Release 0.04 Aug 2025

Merge of callbacks code for upcoming mebis local_ai_connect features.
Fix upgrade.db which was missing the spellcheck fields and breaking the plugin.

### Release 0.03 May 2025

Fixed compatibility with Moodle 5.0, thanks to Philipp Memmel of Mebis-lp for the hint about Dependency Injection.

In question editing form changed sample answer allowing multiple sample responses. This saves multiple responses
to be tested against the prompt. Make the spinner prettier for the web service call in the editing form.

Fix backup/restore and xml import/export


### Release 0.02 Dec 2024

Merged in code from https://github.com/mebis-lp/moodle-qtype_aitext
Who have have extensive experience with live use of the question type.

It is now possible to select from three different "back end" systems for connecting to the LLM. These are

* Tool AI Connect
* Moodle 4.5 AI Subsystem
* Local AI Manager

Tool AI Connect was the only way previously. The Moodle 4.5 AI subsystem only supports OpenAI ChatGPT and Microsoft Azure (which supports the Open AI Models).

Local AI Manager support Openai (ChatGPT), Ollama, and has other interesting features including this from the readme

https://github.com/mebis-lp/moodle-local_ai_manager/blob/main/README.md

"The AI manager provides the key feature of being a multi-tenant AI backend which is the main reason you should be using this plugin for providing AI functionality in your moodle instance instead of the moodle core AI subsystem."

Removed the ability to pick a different model for each question.

New configuration options in settings.php

Marks prompt in the editing interface is optional

Translation of the response is now optional

Big thanks to Philipp Memmel for help with the switchable backend settings to work and for testing and many other things.

Thanks to Farah Ahmad of Aga Khan University for reporting an issue with plagiarism plugins.

Thanks to Matt Metzgar for reporting an issue with the tranlation postfix.

### Release 0.01 May 2024

Version 2024050300

Many thanks to Justin Hunt of Poodll fame https://poodll.com/moodle for contributing code
to allw the testing of prompts from within the question editing form.

Many thanks to Alexander Mikasch of Moodle.NRW (https://moodlenrw.de/) for reporting a prompt injection issue

Refined the default prompt settings to ensure Ollama/mistral returns a number when grading

The model field in the plugins settings can now accept a comma separated list. If there
is more than one model the question editor form will show a dropdown with available models. The selected model is written to the database and will be used as part of the connection to the AI system.

Add model name to disclaimer if configured in settings as [[model]]

Many thanks to Peter Mayer for fixes to coding standards and for code to make the prompt field required. Also for being generally very encouraging.

