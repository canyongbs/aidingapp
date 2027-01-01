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

use AidingApp\Report\Filament\Widgets\RefreshWidget;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\travelTo;
use function Tests\htmlText;

beforeEach(function (): void {
    actingAs(User::factory()->create(['timezone' => 'America/Phoenix']));

    travelTo(Carbon::parse('2026-12-31 16:42:00', 'UTC'));

    Cache::tags(['{test-refresh-widget}'])->put('updated-time', now()->subMinutes(5), now()->addHour());
});

it('displays the relative and exact last refresh time in the timezone of the user', function (): void {
    $html = Livewire::test(RefreshWidget::class, ['cacheTag' => 'test-refresh-widget'])->html();

    expect(htmlText($html, '//p'))->toBe('Last refreshed 5 minutes ago')
        ->and(htmlText($html, '//time'))->toBe('Dec 31, 2026 at 9:37 AM MST')
        ->and(htmlText($html, '//time/@datetime'))->toBe('2026-12-31T09:37:00-07:00');
});

it('keeps the last refresh time of the page while polling', function (): void {
    $component = Livewire::test(RefreshWidget::class, ['cacheTag' => 'test-refresh-widget']);

    Cache::tags(['{test-refresh-widget}'])->flush();

    travelTo(now()->addMinute());

    $component->call('$refresh');

    expect(htmlText($component->html(), '//p'))->toBe('Last refreshed 6 minutes ago')
        ->and(htmlText($component->html(), '//time'))->toBe('Dec 31, 2026 at 9:37 AM MST');
});

it('can refresh the report', function (): void {
    $component = Livewire::test(RefreshWidget::class, ['cacheTag' => 'test-refresh-widget']);

    expect(htmlText($component->html(), '//time'))->toBe('Dec 31, 2026 at 9:37 AM MST');

    $component
        ->call('removeWidgetCache', 'test-refresh-widget')
        ->assertDispatched('refresh-widgets')
        ->assertNotified('Report successfully refreshed!');

    expect(htmlText($component->html(), '//time'))->toBe('Dec 31, 2026 at 9:42 AM MST');
});
