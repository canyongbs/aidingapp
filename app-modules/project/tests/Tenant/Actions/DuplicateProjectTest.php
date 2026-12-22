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

    expect($duplicate->{$relationship}->modelKeys())->toEqualCanonicalizing($related->modelKeys());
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
        ->and($project->managerUsers->modelKeys())->toBe([$manager->getKey()]);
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

    Event::listen('eloquent.created: ' . ProjectGuest::class, fn (): never => throw new RuntimeException('Duplication failed.'));

    expect(fn () => app(DuplicateProject::class)($project, 'Copied Project'))
        ->toThrow(RuntimeException::class, 'Duplication failed.');

    expect(Project::query()->count())->toBe($projectCount)
        ->and(DB::table('project_manager_users')->count())->toBe($managerUserCount);
});
