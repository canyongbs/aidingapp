{{--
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
--}}
@php
    use Illuminate\Support\Carbon;
@endphp

<div>
    <x-filament::section :contained="false">
        <x-slot name="heading">Notes</x-slot>

        <x-slot name="afterHeader">
            <x-filament::badge color="gray">
                {{ trans_choice(':count note|:count notes', $notesCount) }}
            </x-filament::badge>
        </x-slot>

        @if ($hasEarlierNotes)
            <div class="mb-6 flex justify-center">
                <x-filament::button wire:click="loadEarlierNotes" color="gray" size="sm" icon="heroicon-m-arrow-up">
                    Show earlier notes
                </x-filament::button>
            </div>
        @endif

        @forelse ($notesByDate as $date => $notes)
            <div @class(['mt-8' => ! $loop->first])>
                <div class="flex items-center gap-x-3">
                    <div class="h-px flex-1 bg-gray-200 dark:bg-white/10"></div>
                    <span class="text-xs font-medium text-gray-500 dark:text-gray-400">
                        {{ Carbon::parse($date, $timezone)->format('F j, Y · T') }}
                    </span>
                    <div class="h-px flex-1 bg-gray-200 dark:bg-white/10"></div>
                </div>

                <ul class="mt-6 flex flex-col gap-y-6">
                    @foreach ($notes as $note)
                        @php
                            $author = $note->createdBy;
                            $createdAt = $note->created_at->copy()->setTimezone($timezone);
                            $updatedAt = $note->updated_at->copy()->setTimezone($timezone);
                            $wasEdited = $note->updated_at->notEqualTo($note->created_at);
                        @endphp

                        <li wire:key="knowledge-base-item-note-{{ $note->getKey() }}" class="flex gap-x-3">
                            @if ($author)
                                <x-filament-panels::avatar.user :user="$author" size="size-9" class="shrink-0" />
                            @else
                                <div
                                    class="flex size-9 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-white/10 dark:text-gray-500"
                                >
                                    <x-filament::icon icon="heroicon-m-user" class="size-5" />
                                </div>
                            @endif

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-sm font-semibold text-gray-950 dark:text-white">
                                        {{ $author?->full_name ?? 'Unknown User' }}
                                    </span>

                                    <div class="ms-auto flex items-center gap-x-1">
                                        <time
                                            datetime="{{ $createdAt->toIso8601String() }}"
                                            title="{{ $createdAt->format('M j, Y g:i a (T)') }}"
                                            class="text-xs text-gray-500 dark:text-gray-400"
                                        >
                                            {{ $createdAt->format('g:i a') }}
                                        </time>

                                        {{ ($this->editNoteAction)(['note' => $note->getKey()]) }}
                                        {{ ($this->deleteNoteAction)(['note' => $note->getKey()]) }}
                                    </div>
                                </div>

                                <div
                                    class="mt-2 rounded-xl bg-gray-50 px-4 py-3 text-sm text-gray-950 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-white dark:ring-white/10"
                                >
                                    <p class="break-words whitespace-pre-line">{{ $note->content }}</p>
                                </div>

                                @if ($wasEdited)
                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        Edited by {{ $note->lastUpdatedBy?->full_name ?? 'Unknown User' }} ·
                                        {{ $updatedAt->format('M j, Y g:i a (T)') }}
                                    </p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <x-filament::empty-state
                heading="No notes yet"
                description="Notes added to this article will appear here."
                icon="heroicon-o-chat-bubble-left-right"
                :contained="false"
            />
        @endforelse

        @if ($canCreateNotes)
            <x-slot name="footer">
                <div class="mt-4">
                    <form wire:submit="create">
                        {{ $this->form }}
                    </form>
                </div>
            </x-slot>
        @endif
    </x-filament::section>

    <x-filament-actions::modals />
</div>
