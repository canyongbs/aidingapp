<?php

use AidingApp\Ai\Enums\AiModel;
use AidingApp\Ai\Settings\AiIntegratedAssistantSettings;

it('uses GPT 5.6 Luna when the default model is not set', function (): void {
    $settings = app(AiIntegratedAssistantSettings::class);
    $settings->default_model = null;

    expect($settings->getDefaultModel())->toBe(AiModel::OpenAiGpt56Luna);
});

it('preserves an explicitly configured model', function (): void {
    $settings = app(AiIntegratedAssistantSettings::class);
    $settings->default_model = AiModel::OpenAiGpt6Luna;

    expect($settings->getDefaultModel())->toBe(AiModel::OpenAiGpt6Luna);
});
