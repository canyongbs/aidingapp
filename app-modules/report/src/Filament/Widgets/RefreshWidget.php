<?php

/*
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
*/

namespace AidingApp\Report\Filament\Widgets;

use App\Models\User;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class RefreshWidget extends StatsOverviewReportWidget
{
    public Carbon $lastRefreshTime;

    protected string $view = 'report::filament.pages.report-refresh-widgets';

    protected int | string | array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public function mount(string $cacheTag): void
    {
        parent::mount($cacheTag);

        $this->lastRefreshTime = $this->getCachedRefreshTime();
    }

    public function render(): View
    {
        $user = auth()->user();
        assert($user instanceof User);

        // Livewire only keeps the UTC offset between requests, so the named timezone is reapplied on each render.
        $this->lastRefreshTime->setTimezone($user->getTimezone());

        return parent::render();
    }

    public function removeWidgetCache(string $cacheTag): void
    {
        Cache::tags(["{{$cacheTag}}"])->flush();

        $this->lastRefreshTime = $this->getCachedRefreshTime();

        $this->dispatch('refresh-widgets');

        Notification::make()
            ->title('Report successfully refreshed!')
            ->success()
            ->send();
    }

    /**
     * Read only when the page loads or is refreshed, so that polling never shows a newer time than the report widgets.
     */
    protected function getCachedRefreshTime(): Carbon
    {
        return Carbon::parse(
            Cache::tags(["{{$this->cacheTag}}"])->remember(
                'updated-time',
                now()->addHours(24),
                fn (): CarbonInterface => now()
            )
        );
    }
}
