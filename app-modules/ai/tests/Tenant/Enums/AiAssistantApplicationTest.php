<?php

use AidingApp\Ai\Enums\AiAssistantApplication;
use AidingApp\Ai\Enums\AiModel;
use AidingApp\Ai\Settings\AiSettings;

it('uses GPT 5.6 Luna when the copilot default model is not set', function (): void {
    $settings = app(AiSettings::class);
    $settings->default_model = null;
    $settings->save();

    expect(AiAssistantApplication::Copilot->getDefaultModel())->toBe(AiModel::OpenAiGpt56Luna);
});

it('preserves an explicitly configured copilot model', function (): void {
    $settings = app(AiSettings::class);
    $settings->default_model = AiModel::OpenAiGpt6Luna;
    $settings->save();

    expect(AiAssistantApplication::Copilot->getDefaultModel())->toBe(AiModel::OpenAiGpt6Luna);
});

it('uses the test model for the test application', function (): void {
    expect(AiAssistantApplication::Test->getDefaultModel())->toBe(AiModel::Test);
});
