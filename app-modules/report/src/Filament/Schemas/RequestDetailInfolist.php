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

namespace AidingApp\Report\Filament\Schemas;

use AidingApp\Report\Filament\Pages\RequestDetail;
use AidingApp\Report\Livewire\RequestDetailMediaTable;
use AidingApp\ServiceManagement\Actions\GetServiceRequestUpdatesTimeline;
use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Schemas\ServiceRequestInfolist;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;

class RequestDetailInfolist
{
    /**
     * @return array<Component>
     */
    public static function components(): array
    {
        return [
            ServiceRequestInfolist::headerSection(isReadOnly: true),
            ServiceRequestInfolist::titleSection(isReadOnly: true),
            ServiceRequestInfolist::descriptionSection(isReadOnly: true),
            static::filesSection(),
            ServiceRequestInfolist::formDetailsSection(isReadOnly: true)->collapsed(),
            static::updatesSection(),
        ];
    }

    protected static function filesSection(): Section
    {
        return Section::make('Uploaded Files')
            ->schema([
                Livewire::make(RequestDetailMediaTable::class, fn (): array => [
                    'collectionName' => app(ResolveUploadsMediaCollectionForServiceRequest::class)->__invoke()->getName(),
                ])->key(fn (ServiceRequest $record): string => "request-detail-files-{$record->getKey()}"),
            ]);
    }

    protected static function updatesSection(): Section
    {
        return Section::make('Updates')
            ->afterHeader([
                Text::make(fn (ServiceRequest $record): string => trans_choice(':count update|:count updates', $record->serviceRequestUpdates()->count()))
                    ->badge()
                    ->color('gray'),
            ])
            ->schema([
                View::make('service-management::livewire.partials.service-request-updates-timeline')
                    ->viewData(fn (ServiceRequest $record, RequestDetail $livewire): array => [
                        ...app(GetServiceRequestUpdatesTimeline::class)($record, $livewire->visibleUpdatesLimit),
                        'isReadOnly' => true,
                    ]),
            ]);
    }
}
