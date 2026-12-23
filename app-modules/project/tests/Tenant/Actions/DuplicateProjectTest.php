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
use AidingApp\Project\Models\Pipeline;
use AidingApp\Project\Models\PipelineStage;
use AidingApp\Project\Models\Project;
use AidingApp\Project\Models\ProjectGuest;
use AidingApp\Project\Models\ProjectMilestone;
use AidingApp\Project\Models\Scopes\ActivePipelineFirst;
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

describe('pipelines', function (): void {
    it('copies the pipelines to the new project', function (): void {
        $project = Project::factory()->create();
        $pipelineOne = Pipeline::factory()->for($project)->create();
        $pipelineTwo = Pipeline::factory()->for($project)->create();

        $duplicate = app(DuplicateProject::class)($project, 'Copied Project');

        $copiedPipelineOne = $duplicate->pipelines()->where('name', $pipelineOne->name)->sole();
        $copiedPipelineTwo = $duplicate->pipelines()->where('name', $pipelineTwo->name)->sole();

        expect($duplicate->pipelines()->count())->toBe(2)
            ->and($copiedPipelineOne->isNot($pipelineOne))->toBeTrue()
            ->and($copiedPipelineOne->description)->toBe($pipelineOne->description)
            ->and($copiedPipelineTwo->isNot($pipelineTwo))->toBeTrue()
            ->and($copiedPipelineTwo->description)->toBe($pipelineTwo->description);
    });

    it('copies the stages to the matching new pipeline', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stageOne = PipelineStage::factory()->for($pipeline)->create(['order' => 1]);
        $stageTwo = PipelineStage::factory()->for($pipeline)->create(['order' => 2]);

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();

        $copiedStageOne = $copiedPipeline->stages()->where('name', $stageOne->name)->sole();
        $copiedStageTwo = $copiedPipeline->stages()->where('name', $stageTwo->name)->sole();

        expect($copiedPipeline->stages()->count())->toBe(2)
            ->and($copiedStageOne->order)->toBe($stageOne->order)
            ->and($copiedStageOne->classification)->toBe($stageOne->classification)
            ->and($copiedStageTwo->order)->toBe($stageTwo->order)
            ->and($copiedStageTwo->classification)->toBe($stageTwo->classification);
    });

    it('copies the milestones to the matching new pipeline', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $milestoneOne = ProjectMilestone::factory()->for($pipeline)->create();
        $milestoneTwo = ProjectMilestone::factory()->for($pipeline)->create();

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();

        $copiedMilestoneOne = $copiedPipeline->milestones()->where('title', $milestoneOne->title)->sole();
        $copiedMilestoneTwo = $copiedPipeline->milestones()->where('title', $milestoneTwo->title)->sole();

        expect($copiedPipeline->milestones()->count())->toBe(2)
            ->and($copiedMilestoneOne->description)->toBe($milestoneOne->description)
            ->and($copiedMilestoneOne->target_date?->toDateString())->toBe($milestoneOne->target_date?->toDateString())
            ->and($copiedMilestoneTwo->description)->toBe($milestoneTwo->description)
            ->and($copiedMilestoneTwo->target_date?->toDateString())->toBe($milestoneTwo->target_date?->toDateString());
    });

    it('does not copy archived pipelines or anything in them', function (): void {
        $project = Project::factory()->create();
        $archivedPipeline = Pipeline::factory()->for($project)->create(['archived_at' => now()]);
        PipelineStage::factory()->for($archivedPipeline)->create();
        ProjectMilestone::factory()->for($archivedPipeline)->create();

        $duplicate = app(DuplicateProject::class)($project, 'Copied Project');

        expect($duplicate->pipelines()->exists())->toBeFalse()
            ->and(PipelineStage::query()->count())->toBe(1)
            ->and(ProjectMilestone::query()->count())->toBe(1);
    });

    it('does not copy archived stages or milestones', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        PipelineStage::factory()->for($pipeline)->create(['archived_at' => now()]);
        $milestone = ProjectMilestone::factory()->for($pipeline)->create();
        ProjectMilestone::factory()->for($pipeline)->create(['archived_at' => now()]);

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();

        expect($copiedPipeline->stages()->pluck('name')->all())->toBe([$stage->name])
            ->and($copiedPipeline->milestones()->pluck('title')->all())->toBe([$milestone->title]);
    });

    it('does not copy deleted milestones', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $milestone = ProjectMilestone::factory()->for($pipeline)->create();
        ProjectMilestone::factory()->for($pipeline)->create()->delete();

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();

        expect($copiedPipeline->milestones()->withTrashed()->pluck('title')->all())->toBe([$milestone->title]);
    });

    it('keeps the same active pipeline', function (): void {
        $createdAt = now()->subDay();

        $project = Project::factory()->create();
        Pipeline::factory()->for($project)->count(2)->create(['created_at' => $createdAt]);
        // The lowest ID breaks the tie on `created_at`.
        $activePipeline = Pipeline::factory()->for($project)->create(['id' => '00000000-0000-4000-8000-000000000000', 'created_at' => $createdAt]);

        expect($project->pipelines()->tap(new ActivePipelineFirst())->first()?->is($activePipeline))->toBeTrue();

        $duplicate = app(DuplicateProject::class)($project, 'Copied Project');

        expect($duplicate->pipelines()->tap(new ActivePipelineFirst())->first()?->name)->toBe($activePipeline->name);
    });

    it('creates the pipelines, stages and milestones as the current user', function (): void {
        $creator = User::factory()->create();
        actingAs($creator);

        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $milestone = ProjectMilestone::factory()->for($pipeline)->for($creator, 'createdBy')->create();

        expect($pipeline->created_by_id)->toBe($creator->getKey())
            ->and($stage->created_by_id)->toBe($creator->getKey())
            ->and($milestone->created_by_id)->toBe($creator->getKey());

        $duplicator = User::factory()->create();
        actingAs($duplicator);

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();
        $copiedStage = $copiedPipeline->stages()->sole();
        $copiedMilestone = $copiedPipeline->milestones()->sole();

        expect($copiedPipeline->created_by_id)->toBe($duplicator->getKey())
            ->and($copiedPipeline->last_updated_by_id)->toBe($duplicator->getKey())
            ->and($copiedStage->created_by_id)->toBe($duplicator->getKey())
            ->and($copiedStage->last_updated_by_id)->toBe($duplicator->getKey())
            ->and($copiedMilestone->created_by_id)->toBe($duplicator->getKey());
    });

    it('leaves the original pipelines, stages and milestones unchanged', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $milestone = ProjectMilestone::factory()->for($pipeline)->create();

        $attributes = fn (): array => [
            $pipeline->refresh()->getAttributes(),
            $stage->refresh()->getAttributes(),
            $milestone->refresh()->getAttributes(),
        ];

        $before = $attributes();

        app(DuplicateProject::class)($project, 'Copied Project');

        expect($attributes())->toBe($before);
    });
});
