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

namespace AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\Schemas\Components;

use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use App\Features\KnowledgeBaseArticleExpirationFeature;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Filament\Forms\Components\DateTimePicker;

class KnowledgeBaseItemExpiresAtDateTimePicker
{
    public static function make(): DateTimePicker
    {
        return DateTimePicker::make('expires_at')
            ->label('Expiration Date')
            ->seconds(false)
            ->minDate(function (DateTimePicker $component, ?KnowledgeBaseItem $record, mixed $state): ?CarbonInterface {
                $savedExpiresAt = $record?->expires_at;

                // A saved expiration date that has already passed stays valid while unchanged, so other edits can still be saved.
                if ($savedExpiresAt?->isPast() && is_string($state) && filled($state) && Carbon::parse($state, config('app.timezone'))->equalTo($savedExpiresAt)) {
                    return null;
                }

                // Filament checks the limit against the wall-clock time entered in the picker's timezone, and rounds it down to the start of the minute.
                // Rounding up to the next minute stops a time earlier in the current minute from passing.
                return now($component->getTimezone())->ceilMinute()->shiftTimezone(config('app.timezone'));
            })
            ->validationMessages([
                'after_or_equal' => 'The expiration date must be in the future.',
            ])
            ->visible(fn (): bool => KnowledgeBaseArticleExpirationFeature::active());
    }
}
