{{--
    <COPYRIGHT>
    
    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.
    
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
<x-filament-widgets::widget>
    {{-- Polling keeps the relative time current while the report is left open. --}}
    <div
        class="flex w-full flex-col gap-3 rounded-xl border border-gray-200 bg-gray-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-white/10 dark:bg-white/5"
        wire:poll.60s
    >
        <div class="flex items-center gap-3">
            <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white dark:bg-gray-900">
                <x-filament::icon class="size-5 text-gray-500 dark:text-gray-400" icon="heroicon-o-clock" />
            </div>

            <div class="flex flex-col gap-1 text-sm lg:flex-row lg:items-center lg:gap-3">
                <p class="text-gray-700 dark:text-gray-200">
                    Last refreshed
                    <span class="font-semibold text-gray-950 dark:text-white">
                        {{ $lastRefreshTime->diffForHumans() }}
                    </span>
                </p>

                <span class="hidden h-4 w-px bg-gray-300 lg:block dark:bg-white/20" aria-hidden="true"></span>

                <time class="text-gray-500 dark:text-gray-400" datetime="{{ $lastRefreshTime->toIso8601String() }}">
                    {{ $lastRefreshTime->format('M j, Y \a\t g:i A T') }}
                </time>
            </div>
        </div>

        <x-filament::button
            class="shrink-0 self-end sm:self-auto"
            type="button"
            icon="heroicon-m-arrow-path"
            wire:click="removeWidgetCache('{{ $this->cacheTag }}')"
        >
            Refresh
        </x-filament::button>
    </div>
</x-filament-widgets::widget>
