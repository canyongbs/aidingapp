<?php

namespace AidingApp\Project\Filament\Resources\Projects\Forms\Components;

use Filament\Forms\Components\TextInput;
use Illuminate\Validation\Rules\Unique;

class ProjectNameInput
{
    public static function make(bool $ignoreRecord = false): TextInput
    {
        return TextInput::make('name')
            ->required()
            ->string()
            ->unique(ignoreRecord: $ignoreRecord, modifyRuleUsing: fn (Unique $rule): Unique => $rule->withoutTrashed())
            ->maxLength(255);
    }
}
