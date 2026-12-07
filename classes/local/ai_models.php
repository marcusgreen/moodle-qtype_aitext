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

/**
 * The AI models a question can choose from the Generic OpenAI compatible AI provider (aiprovider_genericopenai).
 *
 * The models are only offered when the core AI subsystem backend is used, and only from provider instances that
 * allow plugins to override the model.
 *
 * @package    qtype_aitext
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ai_models {
    /**
     * Get the enabled aiprovider_genericopenai instances that can generate text.
     *
     * @return \core_ai\provider[] The provider instances, empty if the provider is not installed or not used.
     */
    public static function get_genericopenai_providers(): array {
        if (
            get_config('qtype_aitext', 'backend') !== 'core_ai_subsystem'
                || !class_exists(\aiprovider_genericopenai\model_override::class)
        ) {
            return [];
        }
        $action = \core_ai\aiactions\generate_text::class;
        $providers = \core\di::get(\core_ai\manager::class)->get_providers_for_actions([$action], true)[$action] ?? [];
        return array_values(array_filter(
            $providers,
            fn(\core_ai\provider $provider): bool => $provider instanceof \aiprovider_genericopenai\provider,
        ));
    }

    /**
     * Get the text models that can be chosen for a question.
     *
     * These are the text models of every aiprovider_genericopenai instance that allows the model to be overridden. The
     * API server of an instance is asked for its models if they are not known.
     *
     * @return string[] Display names keyed by model name.
     */
    public static function get_model_options(): array {
        $options = [];
        foreach (self::get_genericopenai_providers() as $provider) {
            if (!\aiprovider_genericopenai\model_override::is_override_allowed($provider)) {
                continue;
            }
            \aiprovider_genericopenai\model_registry::fetch_server_models($provider);
            $options += \aiprovider_genericopenai\model_registry::get_model_options(
                \aiprovider_genericopenai\aimodel\openai_base::MODEL_TYPE_TEXT,
                $provider,
            );
        }
        return $options;
    }

    /**
     * Get the model a question with no model of its own uses.
     *
     * This is the model set for the Generate text action of the first AI provider instance the core AI subsystem tries.
     *
     * @return string|null The model name, or null if it is not known.
     */
    public static function get_default_model(): ?string {
        if (get_config('qtype_aitext', 'backend') !== 'core_ai_subsystem') {
            return null;
        }
        $action = \core_ai\aiactions\generate_text::class;
        $providers = \core\di::get(\core_ai\manager::class)->get_providers_for_actions([$action], true)[$action] ?? [];
        $provider = reset($providers);
        if (!$provider) {
            return null;
        }
        $model = trim((string) ($provider->actionconfig[$action]['settings']['model'] ?? ''));
        return $model !== '' ? $model : null;
    }

    /**
     * Get the models set in the tool_aiconnect settings.
     *
     * @return string[] The model names, in the order they are set, with no blank names.
     */
    public static function get_aiconnect_models(): array {
        $models = array_map('trim', explode(',', (string) get_config('tool_aiconnect', 'model')));
        return array_values(array_unique(array_filter($models, fn(string $model): bool => $model !== '')));
    }

    /**
     * Get the options of the model select on the question form.
     *
     * With the core AI subsystem backend these are the provider default and the aiprovider_genericopenai models. With
     * the tool_aimanager backend they are the tool_aiconnect models, if there is more than one. A saved model that is
     * no longer offered is kept, so editing the question does not change it silently.
     *
     * @param string $savedmodel The model saved for the question, or an empty string for none.
     * @return string[] Display names keyed by model name, or an empty array if the form has a hidden model field.
     */
    public static function get_form_options(string $savedmodel = ''): array {
        $genericmodels = self::get_model_options();
        if ($genericmodels) {
            $defaultmodel = self::get_default_model();
            $defaultlabel = $defaultmodel === null
                ? get_string('modelproviderdefault', 'qtype_aitext')
                : get_string('modelproviderdefaultnamed', 'qtype_aitext', $defaultmodel);
            $options = ['' => $defaultlabel] + $genericmodels;
        } else {
            $aiconnectmodels = get_config('qtype_aitext', 'backend') === 'tool_aimanager'
                ? self::get_aiconnect_models()
                : [];
            if (count($aiconnectmodels) < 2) {
                return [];
            }
            $options = array_combine($aiconnectmodels, $aiconnectmodels);
        }
        $savedmodel = trim($savedmodel);
        if ($savedmodel !== '' && !array_key_exists($savedmodel, $options)) {
            $options[$savedmodel] = get_string('modelnotoffered', 'qtype_aitext', $savedmodel);
        }
        return $options;
    }

    /**
     * Get the value of the hidden model field on the question form, used when there is no model to choose.
     *
     * @return string The only tool_aiconnect model with the tool_aimanager backend, otherwise an empty string for the
     *     provider default.
     */
    public static function get_hidden_model(): string {
        if (get_config('qtype_aitext', 'backend') !== 'tool_aimanager') {
            return '';
        }
        return self::get_aiconnect_models()[0] ?? '';
    }

    /**
     * Get the model to use for a request when the model comes from the client, as when a response is evaluated on the
     * question form.
     *
     * Only a model the backend offers is used, so a request cannot name any model it likes. Any other model gives the
     * default, as the provider would use the default for a model it does not offer.
     *
     * @param string $model The model asked for.
     * @return string The model, or an empty string for the default.
     */
    public static function get_request_model(string $model): string {
        $model = trim($model);
        if ($model === '') {
            return '';
        }
        $backend = get_config('qtype_aitext', 'backend');
        if ($backend === 'core_ai_subsystem') {
            $offered = array_keys(self::get_model_options());
        } else if ($backend === 'tool_aimanager') {
            $offered = self::get_aiconnect_models();
        } else {
            $offered = [];
        }
        return in_array($model, $offered, true) ? $model : '';
    }

    /**
     * Whether aiprovider_genericopenai is used, but no instance allows the model to be overridden.
     *
     * @return bool
     */
    public static function is_override_disabled(): bool {
        $providers = self::get_genericopenai_providers();
        foreach ($providers as $provider) {
            if (\aiprovider_genericopenai\model_override::is_override_allowed($provider)) {
                return false;
            }
        }
        return $providers !== [];
    }
}
