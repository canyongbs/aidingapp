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

use AidingApp\Contact\Models\Contact;
use App\Filament\Widgets\ContactGrowthChart;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Tests\asSuperAdmin;

it('excludes archived contacts', function (): void {
    asSuperAdmin();

    Contact::factory()->count(2)->create();
    Contact::factory()->archived()->create();
    Contact::factory()->archived()->create(['created_at' => now()->subYears(2)]);
    Contact::factory()->create(['created_at' => now()->subYears(2)]);

    $widget = Livewire::test(ContactGrowthChart::class)->instance();
    assert($widget instanceof ContactGrowthChart);

    $data = (fn (): array => $this->getData())->call($widget);

    expect($data['datasets'][0]['data'])->toHaveCount(12)
        ->and(end($data['datasets'][0]['data']))->toBe(3)
        ->and($data['datasets'][0]['data'][0])->toBe(1);
});

it('lists twelve distinct months when today is the last day of a longer month', function (): void {
    asSuperAdmin();

    Carbon::setTestNow('2026-11-30 12:00:00');

    $widget = Livewire::test(ContactGrowthChart::class)->instance();
    assert($widget instanceof ContactGrowthChart);

    $data = (fn (): array => $this->getData())->call($widget);

    expect($data['labels'])->toHaveCount(12)
        ->toContain('Feb 2026')
        ->and(array_unique($data['labels']))->toHaveCount(12);
});
