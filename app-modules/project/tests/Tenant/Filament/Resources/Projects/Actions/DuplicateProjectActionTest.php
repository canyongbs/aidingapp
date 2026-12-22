<?php

use AidingApp\Project\Filament\Resources\Projects\Pages\ViewProject;
use AidingApp\Project\Filament\Resources\Projects\ProjectResource;
use AidingApp\Project\Models\Project;
use App\Features\DuplicateProjectsFeature;
use App\Models\User;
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
    'name max' => [fn (): string => str()->random(256), 'max'],
    'name unique' => ['Other Project', 'unique'],
    'name unique to the original project' => ['Source Project', 'unique'],
]);

it('hides the `duplicate` action when the `DuplicateProjectsFeature` is inactive', function (): void {
    DuplicateProjectsFeature::deactivate();

    $project = Project::factory()->create();

    Livewire::test(ViewProject::class, ['record' => $project->getRouteKey()])
        ->assertActionHidden('duplicate');
});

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
