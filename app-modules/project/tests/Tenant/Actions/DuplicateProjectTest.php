<?php

use AidingApp\Contact\Models\Contact;
use AidingApp\Contact\Models\Organization;
use AidingApp\Department\Models\Department;
use AidingApp\Project\Actions\DuplicateProject;
use AidingApp\Project\Models\Project;
use AidingApp\Project\Models\ProjectGuest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\actingAs;

it('copies the project details to a new project with the given name', function (): void {
    $project = Project::factory()->create();

    $duplicate = app(DuplicateProject::class)($project, 'Copied Project')->refresh();

    expect($duplicate->getKey())->not->toBe($project->getKey())
        ->and($duplicate->name)->toBe('Copied Project')
        ->and($duplicate->description)->toBe($project->description)
        ->and($duplicate->icon)->toBe($project->icon)
        ->and($duplicate->color)->toBe($project->color)
        ->and($duplicate->department_id)->toBe($project->department_id)
        ->and($duplicate->start_date?->toDateString())->toBe($project->start_date?->toDateString())
        ->and($duplicate->target_completion_date?->toDateString())->toBe($project->target_completion_date?->toDateString());
});

it('gives the new project the same access', function (string $relationship, string $relatedModel): void {
    $project = Project::factory()->create();
    $related = $relatedModel::factory()->count(2)->create();
    $project->{$relationship}()->attach($related);

    $duplicate = app(DuplicateProject::class)($project, 'Copied Project');

    expect($duplicate->{$relationship}()->get()->modelKeys())->toEqualCanonicalizing($related->modelKeys());
})->with([
    'manager users' => ['managerUsers', User::class],
    'manager departments' => ['managerDepartments', Department::class],
    'auditor users' => ['auditorUsers', User::class],
    'auditor departments' => ['auditorDepartments', Department::class],
    'guest contacts' => ['guestContacts', Contact::class],
    'guest organizations' => ['guestOrganizations', Organization::class],
]);

it('leaves the original project unchanged', function (): void {
    $project = Project::factory()->create();
    $manager = User::factory()->create();
    $project->managerUsers()->attach($manager);

    $attributes = $project->refresh()->getAttributes();

    app(DuplicateProject::class)($project, 'Copied Project');

    expect($project->refresh()->getAttributes())->toBe($attributes)
        ->and($project->managerUsers()->get()->modelKeys())->toBe([$manager->getKey()]);
});

it('creates the new project as the current user', function (): void {
    $creator = User::factory()->create();
    $project = Project::factory()->for($creator, 'createdBy')->create();

    $duplicator = User::factory()->create();
    actingAs($duplicator);

    $duplicate = app(DuplicateProject::class)($project, 'Copied Project')->refresh();

    expect($duplicate->createdBy?->is($duplicator))->toBeTrue()
        ->and($project->refresh()->createdBy?->is($creator))->toBeTrue();
});

it('does not archive the new project when the original is archived', function (): void {
    $project = Project::factory()->create();
    $project->archive();

    expect($project->refresh()->isArchived())->toBeTrue();

    $duplicate = app(DuplicateProject::class)($project, 'Copied Project');

    expect($duplicate->refresh()->isArchived())->toBeFalse();
});

it('does not create anything when part of the duplication fails', function (): void {
    $project = Project::factory()->create();
    $project->managerUsers()->attach(User::factory()->create());
    $project->guestContacts()->attach(Contact::factory()->create());

    $projectCount = Project::query()->count();
    $managerUserCount = DB::table('project_manager_users')->count();

    Event::listen('eloquent.created: ' . ProjectGuest::class, fn () => throw new RuntimeException('Duplication failed.'));

    expect(fn () => app(DuplicateProject::class)($project, 'Copied Project'))
        ->toThrow(RuntimeException::class, 'Duplication failed.');

    expect(Project::query()->count())->toBe($projectCount)
        ->and(DB::table('project_manager_users')->count())->toBe($managerUserCount);
});
