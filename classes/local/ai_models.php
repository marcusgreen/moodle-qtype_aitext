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
