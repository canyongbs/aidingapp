<?php

use AidingApp\Ai\Enums\AiModel;
use AidingApp\Ai\Enums\AiModelApplicabilityFeature;
use AidingApp\Ai\Models\AiAssistant;
use AidingApp\Ai\Settings\AiIntegratedAssistantSettings;
use AidingApp\Ai\Settings\AiSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Factories\SettingsRepositoryFactory;

return new class () extends Migration {
    public function up(): void
    {
        DB::transaction(function (): void {
            $retiredModels = AiModelApplicabilityFeature::RETIRED_MODELS;

            $repository = SettingsRepositoryFactory::create('database');

            foreach (['ai', 'ai-integrated-assistant'] as $group) {
                if (in_array($repository->getPropertyPayload($group, 'default_model'), $retiredModels, true)) {
                    $repository->updatePropertiesPayload($group, [
                        'default_model' => AiModel::OpenAiGpt56Luna->value,
                    ]);
                }
            }

            AiAssistant::withTrashed()
                ->whereIn('model', $retiredModels)
                ->update(['model' => AiModel::OpenAiGpt56Luna->value]);

            $features = $repository->getPropertyPayload('ai', 'open_ai_gpt_56_luna_applicable_features');
            assert(is_array($features));

            foreach ([
                'open_ai_gpt_5_applicable_features',
                'open_ai_gpt_5_mini_applicable_features',
                'open_ai_gpt_5_nano_applicable_features',
                'open_ai_gpt_54_mini_applicable_features',
                'open_ai_gpt_54_nano_applicable_features',
            ] as $property) {
                $retiredFeatures = $repository->getPropertyPayload('ai', $property);
                assert(is_array($retiredFeatures));

                $features = array_merge($features, $retiredFeatures);
            }

            $repository->updatePropertiesPayload('ai', [
                'open_ai_gpt_56_luna_applicable_features' => array_values(array_unique($features)),
            ]);
        });
    }

    public function down(): void {}
};
