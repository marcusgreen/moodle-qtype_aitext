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
 * Aitext question type backup
 *
 * @package    qtype_aitext
 * @subpackage backup-moodle2
 * @copyright  2024 Marcus Green

 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Provide the necessary information needed to restore one aitext instance
 *
 * restore plugin class that provides the necessary information
 * needed to restore one aitext qtype plugin
 *
 * @copyright  2024 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_aitext_plugin extends restore_qtype_plugin {
    /**
     * Returns the paths to be handled by the plugin at question level
     */
    protected function define_question_plugin_structure() {

        $paths = [];

        // This qtype uses question_answers, add them.
        $this->add_question_question_answers($paths);

        // Add own qtype stuff.
        $elename = 'aitext';
        // We use get_recommended_name() so this works.
        $elepath = $this->get_pathfor('/aitext');
        $paths[] = new restore_path_element($elename, $elepath);

        $elename = 'sampleresponse';
        $elepath = $this->get_pathfor('/sampleresponses/sampleresponse');
        $paths[] = new restore_path_element($elename, $elepath);
        return $paths;
    }


    /**
     * Convert the backup structure of this question type into a structure matching its question data
     *
     * This should take the hierarchical array of tags from the question's backup structure, and return a structure that matches
     * that returned when calling {@see get_question_options()} for this question type.
     * See https://docs.moodle.org/dev/Question_data_structures#Representation_1:_%24questiondata for an explanation of this
     * structure.
     *
     * This data will then be used to produce an identity hash for comparison with questions in the database.
     *
     * This base implementation deals with all common backup elements created by the add_question_*_options() methods in this class,
     * plus elements added by ::define_question_plugin_structure() named for the qtype. The question type will need to extend
     * this function if ::define_question_plugin_structure() adds any other elements to the backup.
     *
     * @param array $backupdata The hierarchical array of tags from the backup.
     * @return \stdClass The questiondata object.
     */
    public static function convert_backup_to_questiondata(array $backupdata): \stdClass {
        // Start with the standard conversion to questiondata.
        $questiondata = parent::convert_backup_to_questiondata($backupdata);

        // Try to get sampleresponses from the backup plugin data rather than querying the DB.
        $qtype = $questiondata->qtype;
        $pluginkey = "plugin_qtype_{$qtype}_question";
        $questiondata->options->sampleresponses = [];

        if (isset($backupdata[$pluginkey]) && isset($backupdata[$pluginkey]['sampleresponses'])) {
            $sampleresponses = $backupdata[$pluginkey]['sampleresponses']['sampleresponse'];
            // Backups made before expected marks were added have none, which is stored as null.
            $questiondata->options->sampleresponses = array_map(
                fn($sr) => (object) array_merge(['expectedmark' => null], $sr),
                $sampleresponses
            );
        }

        return $questiondata;
    }

    /**
     * Return a list of paths to fields to be removed from questiondata before creating an identity hash.
     *
     * Fields that should be excluded from common elements such as answers or numerical units that are used by the plugin will
     * be excluded automatically. This method just needs to define any specific to this plugin, such as foreign keys used in the
     * plugin's tables.
     *
     * The returned array should be a list of slash-delimited paths to locate the fields to be removed from the questiondata object.
     * For example, if you want to remove the field `$questiondata->options->questionid`, the path would be '/options/questionid'.
     * If a field in the path is an array, the rest of the path will be applied to each object in the array. So if you have
     * `$questiondata->options->answers[]`, the path '/options/answers/id' will remove the 'id' field from each element of the
     * 'answers' array.
     *
     * @return array
     */
    protected function define_excluded_identity_hash_fields(): array {
        return [
            '/id',
            '/questionid',
            '/options/sampleresponses/id',
            '/options/sampleresponses/question',
        ];
    }

    /**
     * Process the qtype/aitext element
     *
     * @param array $data
     * @return void
     */
    public function process_aitext($data) {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;

        if (!isset($data->responsetemplate)) {
            $data->responsetemplate = '';
        }
        if (!isset($data->responsetemplateformat)) {
            $data->responsetemplateformat = FORMAT_HTML;
        }

        if (!isset($data->minwordlimit)) {
            $data->minwordlimit = null;
        }
        if (!isset($data->maxwordlimit)) {
            $data->maxwordlimit = null;
        }
        if (!isset($data->attachmentsrequired)) {
            $data->attachmentsrequired = 0;
        }

        // Detect if the question is created or mapped.
        $questioncreated = $this->get_mappingid(
            'question_created',
            $this->get_old_parentid('question')
        ) ? true : false;

        // If the question has been created by restore, we need to create its
        // qtype_aitext too.
        if ($questioncreated) {
            $data->questionid = $this->get_new_parentid('question');
            $newitemid = $DB->insert_record('qtype_aitext', $data);
            $this->set_mapping('qtype_aitext', $oldid, $newitemid);
        }
    }

    /**
     * Process the settings for sampleresponses
     *
     * @param array $data
     */
    public function process_sampleresponse($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;

        // Detect if the question is created or mapped.
        $oldquestionid = $this->get_old_parentid('question');
        $questioncreated = $this->get_mappingid('question_created', $oldquestionid) ? true : false;

        // If the question has been created by restore, we need to create its question_aitext too.
        if ($questioncreated) {
            // Get the new question ID from the parent question.
            $newquestionid = $this->get_new_parentid('question');
            // Adjust value to link back to the questions table.
            $data->question = $newquestionid;
            // Insert record.
            $newitemid = $DB->insert_record('qtype_aitext_sampleresponses', $data);
            // Create mapping (needed for decoding links).
            $this->set_mapping('qtype_aitext_sampleresponses', $oldid, $newitemid);
        }
    }

    /**
     * Return the contents of this qtype to be processed by the links decoder
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('qtype_aitext', 'graderinfo', 'qtype_aitext'),
        ];
    }

    /**
     * When restoring old data, that does not have the aitext options information
     * in the XML, supply defaults.
     */
    protected function after_execute_question() {
        global $DB;
        $qwithoutoptions = $DB->get_records_sql("
                    SELECT q.*
                      FROM {question} q
                      JOIN {backup_ids_temp} bi ON bi.newitemid = q.id
                 LEFT JOIN {qtype_aitext} qeo ON qeo.questionid = q.id
                     WHERE q.qtype = ?
                       AND qeo.id IS NULL
                       AND bi.backupid = ?
                       AND bi.itemname = ?
                ", ['aitext', $this->get_restoreid(), 'question_created']);

        foreach ($qwithoutoptions as $q) {
            $defaultoptions = new stdClass();
            $defaultoptions->questionid = $q->id;
            $defaultoptions->aiprompt = '';
            $defaultoptions->markscheme = '';
            $defaultoptions->sampleresponses = [];
            $defaultoptions->responseformat = 'editor';
            $defaultoptions->responsefieldlines = 15;
            $defaultoptions->minwordlimit = null;
            $defaultoptions->maxwordlimit = null;
            $defaultoptions->attachments = 0;
            $defaultoptions->attachmentsrequired = 0;
            $defaultoptions->graderinfo = '';
            $defaultoptions->model = '';
            $defaultoptions->graderinfoformat = FORMAT_HTML;
            $defaultoptions->responsetemplate = '';
            $defaultoptions->responsetemplateformat = FORMAT_HTML;
            $defaultoptions->maxbytes = 0;
            $defaultoptions->spellcheck = 0;
            $defaultoptions->exemplar = '';
            $DB->insert_record('qtype_aitext', $defaultoptions);
        }
    }
}
