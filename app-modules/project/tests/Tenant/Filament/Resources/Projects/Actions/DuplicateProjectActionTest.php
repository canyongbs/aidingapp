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

use AidingApp\Project\Filament\Resources\Projects\Pages\ViewProject;
use AidingApp\Project\Filament\Resources\Projects\ProjectResource;
use AidingApp\Project\Models\Project;
use App\Features\DuplicateProjectsFeature;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseMissing;
use function Tests\asSuperAdmin;

beforeEach(function (): void {
    DuplicateProjectsFeature::activate();

    asSuperAdmin();
});

it('fills the name with the project name followed by (Copy)', function (): void {
    $project = Project::factory()->create(['name' => 'Campus Renovation']);

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->mountAction('duplicate')
        ->assertSchemaStateSet(['name' => 'Campus Renovation (Copy)']);
});

it('can duplicate a project', function (): void {
    $project = Project::factory()->create();

    assertDatabaseMissing(Project::class, ['name' => 'Copied Project']);

    $livewire = Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->callAction('duplicate', ['name' => 'Copied Project'])
        ->assertHasNoFormErrors()
        ->assertNotified();

    $duplicate = Project::query()->where('name', 'Copied Project')->sole();

    expect($duplicate->getKey())->not->toBe($project->getKey());

    $livewire->assertRedirect(ProjectResource::getUrl('view', ['record' => $duplicate]));
});

it('notifies the user and creates nothing when the duplication fails', function (): void {
    Exceptions::fake();

    $project = Project::factory()->create();

    $projectCount = Project::query()->count();

    Event::listen('eloquent.created: ' . Project::class, fn (): never => throw new RuntimeException('Duplication failed.'));

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->callAction('duplicate', ['name' => 'Copied Project'])
        ->assertNotified('Project Duplication Failed')
        ->assertNoRedirect();

    expect(Project::query()->count())->toBe($projectCount);

    Exceptions::assertReported(RuntimeException::class);
});

it('validates the inputs', function (mixed $name, string $rule): void {
    $project = Project::factory()->create(['name' => 'Source Project']);
    Project::factory()->create(['name' => 'Other Project']);

    $projectCount = Project::query()->count();

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->callAction('duplicate', ['name' => $name])
        ->assertHasFormErrors(['name' => $rule]);

    expect(Project::query()->count())->toBe($projectCount);
})->with([
    'name required' => [null, 'required'],
    'name string' => [1, 'string'],
    'name max' => [str_repeat('a', 256), 'max'],
    'name unique' => ['Other Project', 'unique'],
    'name unique to the original project' => ['Source Project', 'unique'],
]);

describe('authorization', function (): void {
    it('hides the `duplicate` action without the `projects.create` permission', function (): void {
        actingAs(User::factory()->create()->givePermissionTo('projects.view-any', 'projects.*.view'));

        $project = Project::factory()->create();

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionHidden('duplicate')
            ->mountAction('duplicate')
            ->assertActionNotMounted();
    });

    it('shows the `duplicate` action with the `projects.create` permission', function (): void {
        actingAs(User::factory()->create()->givePermissionTo('projects.view-any', 'projects.*.view', 'projects.create'));

        $project = Project::factory()->create();

        Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
            ->assertActionVisible('duplicate');
    });
});
