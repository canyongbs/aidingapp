<?php

use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class () extends SettingsMigration {
    public function up(): void
    {
        DB::transaction(function (): void {
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_model_name');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_base_uri');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_api_key');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_model');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_applicable_features');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_image_generation_deployment');

            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_mini_model_name');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_mini_base_uri');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_mini_api_key');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_mini_model');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_mini_applicable_features');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_mini_image_generation_deployment');

            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_nano_model_name');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_nano_base_uri');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_nano_api_key');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_nano_model');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_nano_applicable_features');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_5_nano_image_generation_deployment');

            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_mini_model_name');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_mini_base_uri');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_mini_api_key');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_mini_model');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_mini_applicable_features');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_mini_image_generation_deployment');

            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_nano_model_name');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_nano_base_uri');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_nano_api_key');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_nano_model');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_nano_applicable_features');
            $this->migrator->deleteIfExists('ai.open_ai_gpt_54_nano_image_generation_deployment');
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (['gpt_5', 'gpt_5_mini', 'gpt_5_nano', 'gpt_54_mini', 'gpt_54_nano'] as $model) {
                $properties = [
                    "ai.open_ai_{$model}_model_name" => [null, false],
                    "ai.open_ai_{$model}_base_uri" => [config("integration-open-ai.{$model}_base_uri"), true],
                    "ai.open_ai_{$model}_api_key" => [config("integration-open-ai.{$model}_api_key"), true],
                    "ai.open_ai_{$model}_model" => [config("integration-open-ai.{$model}_model"), true],
                    "ai.open_ai_{$model}_applicable_features" => [[], false],
                    "ai.open_ai_{$model}_image_generation_deployment" => [null, true],
                ];

                foreach ($properties as $property => [$value, $isEncrypted]) {
                    if (! $this->migrator->exists($property)) {
                        $this->migrator->add($property, $value, $isEncrypted);
                    }
                }
            }
        });
    }
};
