<?php

/*
<COPYRIGHT>

    Copyright © 2016-2026, Canyon GBS Inc. All rights reserved.

    Aiding App® is licensed under the Elastic License 2.0. For more details,
    see <https://github.com/canyongbs/aidingapp/blob/main/LICENSE.>

    Notice:

    - You may not provide the software to third parties as a hosted or managed
      service, where the service provides users with access to any substantial set of
      the features or functionality of the software.
    - You may not move, change, disable, or circumvent the license key functionality
      in the software, and you may not remove or obscure any functionality in the
      software that is protected by the license key.
    - You may not alter, remove, or obscure any licensing, copyright, or other notices
      of the licensor in the software. Any use of the licensor’s trademarks is subject
      to applicable law.
    - Canyon GBS Inc. respects the intellectual property rights of others and expects the
      same in return. Canyon GBS® and Aiding App® are registered trademarks of
      Canyon GBS Inc., and we are committed to enforcing and protecting our trademarks
      vigorously.
    - The software solution, including services, infrastructure, and code, is offered as a
      Software as a Service (SaaS) by Canyon GBS Inc.
    - Use of this software implies agreement to the license terms and conditions as stated
      in the Elastic License 2.0.

    For more information or inquiries please visit our website at
    <https://www.canyongbs.com> or contact us via email at legal@canyongbs.com.

</COPYRIGHT>
*/

use AidingApp\Ai\Enums\AiModel;
use AidingApp\Ai\Models\AiAssistant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\LaravelSettings\Factories\SettingsRepositoryFactory;

return new class () extends Migration {
    /** @var array<string> */
    protected array $retiredModels = [
        'openai_gpt_5',
        'openai_gpt_5_mini',
        'openai_gpt_5_nano',
        'openai_gpt_54_mini',
        'openai_gpt_54_nano',
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $repository = SettingsRepositoryFactory::create('database');

            foreach (['ai', 'ai-integrated-assistant'] as $group) {
                if (in_array($repository->getPropertyPayload($group, 'default_model'), $this->retiredModels, true)) {
                    $repository->updatePropertiesPayload($group, [
                        'default_model' => AiModel::OpenAiGpt56Luna->value,
                    ]);
                }
            }

            AiAssistant::withTrashed()
                ->whereIn('model', $this->retiredModels)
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
