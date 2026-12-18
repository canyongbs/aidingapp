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

namespace AidingApp\Contact\Filament\Resources\ContactResource\RelationManagers;

use AidingApp\Contact\Enums\EmailHealthStatus;
use AidingApp\Contact\Models\Contact;
use AidingApp\Engagement\Filament\Actions\SendEngagementAction;
use AidingApp\Engagement\Models\Engagement;
use AidingApp\Engagement\Models\EngagementResponse;
use AidingApp\Notification\Enums\NotificationChannel;
use AidingApp\Notification\Models\Contracts\CanBeNotified;
use AidingApp\Notification\Models\EmailMessageEvent;
use AidingApp\Timeline\Models\Timeline;
use App\Filament\Concerns\CanBeReadOnly;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class EngagementsRelationManager extends RelationManager
{
    use CanBeReadOnly;

    protected static string $relationship = 'timeline';

    protected static ?string $title = 'Emails';

    public function infolist(Schema $schema): Schema
    {
        return $schema->components(fn (Timeline $record): array => match ($record->timelineable::class) {
            Engagement::class => [
                Tabs::make()
                    ->columnSpanFull()
                    ->tabs([
                        Tab::make('Content')
                            ->schema([
                                TextEntry::make('user.full_name')
                                    ->label('Created By')
                                    ->getStateUsing(fn (Timeline $record): string => $record->timelineable->user->full_name),
                                Fieldset::make('Content')
                                    ->schema([
                                        TextEntry::make('subject')
                                            ->getStateUsing(fn (Timeline $record): ?string => $record->timelineable->subject)
                                            ->hidden(fn ($state): bool => blank($state))
                                            ->columnSpanFull(),
                                        TextEntry::make('body')
                                            ->html()
                                            ->extraAttributes(['class' => 'fi-prose'])
                                            ->getStateUsing(function (Timeline $record): HtmlString {
                                                $engagement = $record->timelineable;

                                                assert($engagement instanceof Engagement);

                                                return $engagement->getBody();
                                            })
                                            ->columnSpanFull(),
                                    ]),
                                Fieldset::make('delivery')
                                    ->label('Delivery Information')
                                    ->columnSpanFull()
                                    ->schema([
                                        TextEntry::make('channel')
                                            ->label('Channel')
                                            ->getStateUsing(function (Timeline $record): string {
                                                /** @var HasDeliveryMethod $timelineable */
                                                $timelineable = $record->timelineable;

                                                return $timelineable->getDeliveryMethod()->getLabel();
                                            }),
                                    ])
                                    ->columns(),
                            ]),
                        Tab::make('Events')
                            ->schema([
                                RepeatableEntry::make('message_events')
                                    ->state(function (Timeline $record) {
                                        $timelineable = $record->timelineable;

                                        if ($timelineable instanceof Engagement) {
                                            return match ($timelineable->channel) {
                                                NotificationChannel::Email => $timelineable->latestEmailMessage->events()->orderByOccurrenceDesc()->get(),
                                                default => [],
                                            };
                                        }
                                    })
                                    ->schema([
                                        Section::make()
                                            ->schema([
                                                TextEntry::make('type')
                                                    ->getStateUsing(fn (EmailMessageEvent $record): string => $record->type?->getLabel()),
                                                TextEntry::make('occurred_at')
                                                    ->getStateUsing(fn (EmailMessageEvent $record): string => $record->occurred_at->format('M j, Y g:i a (T)')),
                                            ])
                                            ->columns(),
                                    ])
                                    ->contained(false),
                            ]),
                    ]),
            ],
            EngagementResponse::class => [
                Flex::make([
                    Section::make([
                        TextEntry::make('subject')
                            ->getStateUsing(fn (Timeline $record): ?string => $record->timelineable->subject)
                            ->hidden(fn ($state): bool => blank($state))
                            ->columnSpanFull(),
                        TextEntry::make('body')
                            ->html()
                            ->extraAttributes(['class' => 'fi-prose'])
                            ->getStateUsing(function (Timeline $record): HtmlString {
                                $engagementResponse = $record->timelineable;

                                assert($engagementResponse instanceof EngagementResponse);

                                return $engagementResponse->getBody();
                            })
                            ->columnSpanFull(),
                    ]),
                    Section::make([
                        TextEntry::make('sent_at')
                            ->getStateUsing(fn (Timeline $record): string => $record->timelineable->sent_at)
                            ->dateTime(),
                    ])->grow(false),
                ])
                    ->from('md')
                    ->columnSpanFull(),
            ],
        });
    }

    public function table(Table $table): Table
    {
        $canAccessEngagements = auth()->user()->can('viewAny', Engagement::class);
        $canAccessEngagementResponses = auth()->user()->can('viewAny', EngagementResponse::class);

        return $table
            ->emptyStateHeading('No emails.')
            ->emptyStateDescription($this->isReadOnly() ? null : 'Create an email to get started.')
            ->defaultSort('record_sortable_date', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->whereHasMorph('timelineable', [
                ...($canAccessEngagements ? [Engagement::class] : []),
                ...($canAccessEngagementResponses ? [EngagementResponse::class] : []),
            ]))
            ->columns([
                TextColumn::make('direction')
                    ->getStateUsing(fn (Timeline $record): string => match ($record->timelineable::class) {
                        Engagement::class => 'Outbound',
                        EngagementResponse::class => 'Inbound',
                    })
                    ->icon(fn (string $state): string => match ($state) {
                        'Outbound' => 'heroicon-o-arrow-up-tray',
                        'Inbound' => 'heroicon-o-arrow-down-tray',
                    }),
                TextColumn::make('type')
                    ->getStateUsing(function (Timeline $record) {
                        /** @var HasDeliveryMethod $timelineable */
                        $timelineable = $record->timelineable;

                        return $timelineable->getDeliveryMethod();
                    }),
                TextColumn::make('record_sortable_date')
                    ->label('Date')
                    ->sortable(),
            ])
            ->headerActions([
                SendEngagementAction::make()
                    ->resolveRecipientsUsing(function (SendEngagementAction $action): Collection {
                        $livewire = $action->getLivewire();

                        assert($livewire instanceof RelationManager);

                        /** @var Collection<int, Model&CanBeNotified> $recipients */
                        $recipients = collect([$livewire->getOwnerRecord()]);

                        return $recipients;
                    })
                    ->visible(fn (): bool => ! $this->isReadOnly())
                    ->disabled(fn (SendEngagementAction $action): bool => ! self::resolveOwnerContact($action)->canReceiveEmail())
                    ->tooltip(fn (SendEngagementAction $action): ?string => self::resolveOwnerContact($action)->canReceiveEmail()
                        ? null
                        : EmailHealthStatus::Bounced->getTooltipText()),
            ])
            ->recordActions([
                ViewAction::make()
                    ->slideOver()
                    ->modalHeading(function (Timeline $record): string {
                        /** @var HasDeliveryMethod $timelineable */
                        $timelineable = $record->timelineable;

                        return "View {$timelineable->getDeliveryMethod()->getLabel()}";
                    }),
            ])
            ->filters([
                SelectFilter::make('direction')
                    ->options([
                        Engagement::class => 'Outbound',
                        EngagementResponse::class => 'Inbound',
                    ])
                    ->modifyQueryUsing(
                        fn (Builder $query, array $data) => $query
                            ->when($data['value'], fn (Builder $query) => $query->whereHasMorph('timelineable', $data['value']))
                    )
                    ->visible($canAccessEngagements && $canAccessEngagementResponses),
            ])
            ->poll('5s');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('viewAny', Engagement::class)
            || auth()->user()->can('viewAny', EngagementResponse::class);
    }

    protected static function resolveOwnerContact(SendEngagementAction $action): Contact
    {
        $livewire = $action->getLivewire();

        assert($livewire instanceof RelationManager);

        $owner = $livewire->getOwnerRecord();

        assert($owner instanceof Contact);

        return $owner;
    }
}
