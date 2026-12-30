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

use AidingApp\Contact\Models\Contact;
use AidingApp\Report\Filament\Pages\RequestDetail;
use AidingApp\Report\Livewire\RequestDetailMediaTable;
use AidingApp\ServiceManagement\Actions\GetServiceRequestUpdatesTimeline;
use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\Schemas\ServiceRequestInfolist;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Illuminate\Support\HtmlString;

class RequestDetailInfolist
{
    /**
     * @return array<Component>
     */
    public static function components(): array
    {
        return [
            static::headerSection(),
            static::titleSection(),
            static::descriptionSection(),
            static::filesSection(),
            ServiceRequestInfolist::formDetailsSection(linkAuthor: false)->collapsed(),
            static::updatesSection(),
        ];
    }

    protected static function headerSection(): Section
    {
        return Section::make()
            ->heading(fn (ServiceRequest $record): HtmlString => new HtmlString(
                view('filament.infolists.components.service-request-heading', [
                    'serviceRequestNumber' => $record->service_request_number,
                    'category' => $record->category,
                    'type' => $record->priorityIncludingTrashed()?->type()->first()?->name,
                ])->render()
            ))
            ->schema([
                Grid::make(3)
                    ->schema([
                        TextEntry::make('respondent')
                            ->label('Customer Contact')
                            ->state(function (ServiceRequest $record): ?HtmlString {
                                $respondent = $record->respondent()->withTrashed()->first();

                                if (! $respondent) {
                                    return null;
                                }

                                return new HtmlString(view('service-management::filament.infolists.respondent-contact', [
                                    'name' => $respondent->{Contact::displayNameKey()},
                                    'type' => $respondent->type->name,
                                    'organizationName' => $respondent->organization?->name,
                                ])->render());
                            })
                            ->placeholder('-'),
                        TextEntry::make('created_at')
                            ->label('Created')
                            ->dateTime()
                            ->hintIcon(null),
                        TextEntry::make('updated_at')
                            ->label('Last Updated')
                            ->dateTime()
                            ->hintIcon(null),
                    ]),
                Grid::make(3)
                    ->schema([
                        TextEntry::make('category')
                            ->label('Category')
                            ->badge(),
                        TextEntry::make('status.name')
                            ->label('Status')
                            ->badge()
                            ->state(fn (ServiceRequest $record): ?string => $record->statusIncludingTrashed()?->name)
                            ->color(fn (ServiceRequest $record): ?string => $record->statusIncludingTrashed()?->color->value),
                        TextEntry::make('priority.name')
                            ->label('Priority')
                            ->state(fn (ServiceRequest $record): ?string => $record->priorityIncludingTrashed()?->name),
                    ]),
            ]);
    }

    protected static function titleSection(): Section
    {
        return Section::make('Title')
            ->schema([
                TextEntry::make('title')
                    ->hiddenLabel(),
            ]);
    }

    protected static function descriptionSection(): Section
    {
        return Section::make('Description')
            ->schema([
                TextEntry::make('close_details')
                    ->hiddenLabel()
                    ->markdown(),
            ]);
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
