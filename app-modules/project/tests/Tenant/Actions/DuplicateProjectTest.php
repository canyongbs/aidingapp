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
use AidingApp\InventoryManagement\Models\Asset;
use AidingApp\Project\Actions\DuplicateProject;
use AidingApp\Project\Models\Pipeline;
use AidingApp\Project\Models\PipelineEntry;
use AidingApp\Project\Models\PipelineStage;
use AidingApp\Project\Models\Project;
use AidingApp\Project\Models\ProjectFile;
use AidingApp\Project\Models\ProjectGuest;
use AidingApp\Project\Models\ProjectMilestone;
use AidingApp\Project\Models\Scopes\ActivePipelineFirst;
use AidingApp\Project\Notifications\PipelineEntryAssignedToUserNotification;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;

use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\MediaLibrary\MediaCollections\Exceptions\DiskCannotBeAccessed;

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

describe('tasks', function (): void {
    it('copies the tasks into the matching stage of the new pipeline', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stageOne = PipelineStage::factory()->for($pipeline)->create(['order' => 1]);
        $stageTwo = PipelineStage::factory()->for($pipeline)->create(['order' => 2]);
        $taskOne = PipelineEntry::factory()->for($stageOne)->create(['is_visible_to_guests' => true]);
        $taskTwo = PipelineEntry::factory()->for($stageTwo)->create(['is_visible_to_guests' => false]);

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();

        $copiedTaskOne = $copiedPipeline->stages()->where('name', $stageOne->name)->sole()->pipelineEntries()->sole();
        $copiedTaskTwo = $copiedPipeline->stages()->where('name', $stageTwo->name)->sole()->pipelineEntries()->sole();

        expect($copiedTaskOne->isNot($taskOne))->toBeTrue()
            ->and($copiedTaskOne->name)->toBe($taskOne->name)
            ->and($copiedTaskOne->description)->toBe($taskOne->description)
            ->and($copiedTaskOne->start_date?->toDateTimeString())->toBe($taskOne->start_date?->toDateTimeString())
            ->and($copiedTaskOne->due?->toDateTimeString())->toBe($taskOne->due?->toDateTimeString())
            ->and($copiedTaskOne->assigned_to_type)->toBe($taskOne->assigned_to_type)
            ->and($copiedTaskOne->assigned_to_id)->toBe($taskOne->assigned_to_id)
            ->and($copiedTaskOne->is_visible_to_guests)->toBeTrue()
            ->and($copiedTaskTwo->isNot($taskTwo))->toBeTrue()
            ->and($copiedTaskTwo->name)->toBe($taskTwo->name)
            ->and($copiedTaskTwo->is_visible_to_guests)->toBeFalse();
    });

    it('links the copied tasks to the matching new milestone', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $milestone = ProjectMilestone::factory()->for($pipeline)->create();
        PipelineEntry::factory()->for($stage)->for($milestone, 'milestone')->create();

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();

        $copiedMilestone = $copiedPipeline->milestones()->where('title', $milestone->title)->sole();
        $copiedTask = $copiedPipeline->stages()->sole()->pipelineEntries()->sole();

        expect($copiedTask->project_milestone_id)->toBe($copiedMilestone->getKey());
    });

    it('copies a task without a milestone when its milestone is not copied', function (Closure $removeMilestone): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $milestone = ProjectMilestone::factory()->for($pipeline)->create();
        $task = PipelineEntry::factory()->for($stage)->for($milestone, 'milestone')->create();

        $removeMilestone($milestone);

        $copiedTask = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole()->stages()->sole()->pipelineEntries()->sole();

        expect($copiedTask->name)->toBe($task->name)
            ->and($copiedTask->project_milestone_id)->toBeNull();
    })->with([
        'archived milestone' => [fn (ProjectMilestone $milestone): bool => $milestone->archive()],
        'deleted milestone' => [fn (ProjectMilestone $milestone) => $milestone->delete()],
    ]);

    it('does not copy archived tasks or tasks in archived stages or pipelines', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $task = PipelineEntry::factory()->for($stage)->create();
        PipelineEntry::factory()->for($stage)->create(['archived_at' => now()]);

        $archivedStage = PipelineStage::factory()->for($pipeline)->create(['archived_at' => now()]);
        PipelineEntry::factory()->for($archivedStage)->create();

        $archivedPipeline = Pipeline::factory()->for($project)->create(['archived_at' => now()]);
        PipelineEntry::factory()->for(PipelineStage::factory()->for($archivedPipeline))->create();

        $copiedPipeline = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole();

        expect($copiedPipeline->entries()->pluck('pipeline_entries.name')->all())->toBe([$task->name]);
    });

    it('links the copied tasks to the same records without copying them', function (string $relationship, string $relatedModel): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $task = PipelineEntry::factory()->for($stage)->create();
        $related = $relatedModel::factory()->count(2)->create();
        $task->{$relationship}()->attach($related);

        $relatedCount = $relatedModel::query()->count();

        $copiedTask = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole()->stages()->sole()->pipelineEntries()->sole();

        expect($copiedTask->{$relationship}->modelKeys())->toEqualCanonicalizing($related->modelKeys())
            ->and($relatedModel::query()->count())->toBe($relatedCount);
    })->with([
        'assets' => ['assets', Asset::class],
        'tickets' => ['serviceRequests', ServiceRequest::class],
    ]);

    it('creates the tasks as the current user', function (): void {
        $creator = User::factory()->create();

        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $task = PipelineEntry::factory()->for($stage)->for($creator, 'createdBy')->create();

        expect($task->created_by)->toBe($creator->getKey());

        $duplicator = User::factory()->create();
        actingAs($duplicator);

        $copiedTask = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole()->stages()->sole()->pipelineEntries()->sole();

        expect($copiedTask->created_by)->toBe($duplicator->getKey());
    });

    it('does not notify the users assigned to the copied tasks', function (): void {
        $assignee = User::factory()->create();

        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        PipelineEntry::factory()->for($stage)->create([
            'assigned_to_type' => $assignee->getMorphClass(),
            'assigned_to_id' => $assignee->getKey(),
        ]);

        Notification::fake();

        $copiedTask = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole()->stages()->sole()->pipelineEntries()->sole();

        expect($copiedTask->assigned_to_id)->toBe($assignee->getKey());

        Notification::assertNothingSent();
    });

    it('notifies users newly assigned to copied tasks after duplication', function (): void {
        $originalAssignee = User::factory()->create();
        $newAssignee = User::factory()->create();

        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        PipelineEntry::factory()->for($stage)->create([
            'assigned_to_type' => $originalAssignee->getMorphClass(),
            'assigned_to_id' => $originalAssignee->getKey(),
        ]);

        Notification::fake();

        $copiedTask = app(DuplicateProject::class)($project, 'Copied Project')->pipelines()->sole()->stages()->sole()->pipelineEntries()->sole();

        $copiedTask->update([
            'assigned_to_type' => $newAssignee->getMorphClass(),
            'assigned_to_id' => $newAssignee->getKey(),
        ]);

        Notification::assertSentTo($newAssignee, PipelineEntryAssignedToUserNotification::class);
    });

    it('leaves the original tasks unchanged', function (): void {
        $project = Project::factory()->create();
        $pipeline = Pipeline::factory()->for($project)->create();
        $stage = PipelineStage::factory()->for($pipeline)->create();
        $milestone = ProjectMilestone::factory()->for($pipeline)->create();
        $task = PipelineEntry::factory()->for($stage)->for($milestone, 'milestone')->create();
        $asset = Asset::factory()->create();
        $task->assets()->attach($asset);

        $attributes = $task->refresh()->getAttributes();

        app(DuplicateProject::class)($project, 'Copied Project');

        expect($task->refresh()->getAttributes())->toBe($attributes)
            ->and($task->assets->modelKeys())->toBe([$asset->getKey()]);
    });
});

describe('files', function (): void {
    it('copies the files to the new project', function (): void {
        $project = Project::factory()->create();
        $file = ProjectFile::factory()->for($project)->create();

        $copiedFile = app(DuplicateProject::class)($project, 'Copied Project')->files()->sole();

        expect($copiedFile->isNot($file))->toBeTrue()
            ->and($copiedFile->description)->toBe($file->description)
            ->and($copiedFile->retention_date)->toBe($file->refresh()->retention_date);
    });

    it('stores a separate copy of each file', function (): void {
        $disk = Storage::fake('s3');

        $project = Project::factory()->create();
        $file = ProjectFile::factory()->for($project)->create();
        $media = $file->addMedia(UploadedFile::fake()->image('plan.png'))->toMediaCollection('file');

        $copiedMedia = app(DuplicateProject::class)($project, 'Copied Project')->files()->sole()->getFirstMedia('file');

        expect($copiedMedia)->not->toBeNull()
            ->and($copiedMedia->isNot($media))->toBeTrue()
            ->and($copiedMedia->disk)->toBe('s3')
            ->and($copiedMedia->file_name)->toBe($media->file_name)
            ->and($copiedMedia->getPathRelativeToRoot())->not->toBe($media->getPathRelativeToRoot());

        $file->delete();

        $disk->assertMissing($media->getPathRelativeToRoot());
        $disk->assertExists($copiedMedia->getPathRelativeToRoot());
    });

    it('creates the files as the current user', function (): void {
        $creator = User::factory()->create();

        $project = Project::factory()->create();
        $file = ProjectFile::factory()->for($project)->for($creator, 'createdBy')->for($creator, 'lastUpdatedBy')->create();

        expect($file->created_by_id)->toBe($creator->getKey())
            ->and($file->last_updated_by_id)->toBe($creator->getKey());

        $duplicator = User::factory()->create();
        actingAs($duplicator);

        $copiedFile = app(DuplicateProject::class)($project, 'Copied Project')->files()->sole();

        expect($copiedFile->created_by_id)->toBe($duplicator->getKey())
            ->and($copiedFile->last_updated_by_id)->toBe($duplicator->getKey());
    });

    it('does not keep any copied attachments when part of the duplication fails', function (): void {
        $disk = Storage::fake('s3');

        $project = Project::factory()->create();
        $mediaOne = ProjectFile::factory()->for($project)->create()->addMedia(UploadedFile::fake()->image('plan.png'))->toMediaCollection('file');
        $mediaTwo = ProjectFile::factory()->for($project)->create()->addMedia(UploadedFile::fake()->image('budget.png'))->toMediaCollection('file');

        $fileCount = ProjectFile::query()->count();
        $copiedFileCount = 0;

        Event::listen('eloquent.created: ' . ProjectFile::class, function () use (&$copiedFileCount): void {
            if (++$copiedFileCount === 2) {
                throw new RuntimeException('Duplication failed.');
            }
        });

        expect(fn () => app(DuplicateProject::class)($project, 'Copied Project'))
            ->toThrow(RuntimeException::class, 'Duplication failed.');

        expect(ProjectFile::query()->count())->toBe($fileCount)
            ->and($disk->allFiles())->toEqualCanonicalizing([
                $mediaOne->getPathRelativeToRoot(),
                $mediaTwo->getPathRelativeToRoot(),
            ]);
    });

    it('does not keep an attachment that failed partway through copying', function (): void {
        $disk = Storage::fake('s3');

        $project = Project::factory()->create();
        $media = ProjectFile::factory()->for($project)->create()->addMedia(UploadedFile::fake()->image('plan.png'))->toMediaCollection('file');

        Event::listen(MediaHasBeenAddedEvent::class, fn (): never => throw new RuntimeException('Duplication failed.'));

        expect(fn () => app(DuplicateProject::class)($project, 'Copied Project'))
            ->toThrow(RuntimeException::class, 'Duplication failed.');

        expect($disk->allFiles())->toBe([$media->getPathRelativeToRoot()]);
    });

    it('does not duplicate the project when an attachment cannot be read', function (): void {
        $disk = Storage::fake('s3');

        $project = Project::factory()->create();
        $media = ProjectFile::factory()->for($project)->create()->addMedia(UploadedFile::fake()->image('plan.png'))->toMediaCollection('file');
        $disk->delete($media->getPathRelativeToRoot());

        $projectCount = Project::query()->count();
        $fileCount = ProjectFile::query()->count();

        expect(fn () => app(DuplicateProject::class)($project, 'Copied Project'))
            ->toThrow(DiskCannotBeAccessed::class);

        expect(Project::query()->count())->toBe($projectCount)
            ->and(ProjectFile::query()->count())->toBe($fileCount)
            ->and($disk->allFiles())->toBe([]);
    });

    it('leaves the original files unchanged', function (): void {
        $disk = Storage::fake('s3');

        $project = Project::factory()->create();
        $file = ProjectFile::factory()->for($project)->create();
        $media = $file->addMedia(UploadedFile::fake()->image('plan.png'))->toMediaCollection('file');

        $attributes = $file->refresh()->getAttributes();

        app(DuplicateProject::class)($project, 'Copied Project');

        expect($file->refresh()->getAttributes())->toBe($attributes)
            ->and($file->getMedia('file')->modelKeys())->toBe([$media->getKey()]);

        $disk->assertExists($media->getPathRelativeToRoot());
    });
});
