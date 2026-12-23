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

namespace AidingApp\Project\Actions;

use AidingApp\Project\Models\Pipeline;
use AidingApp\Project\Models\PipelineEntry;
use AidingApp\Project\Models\PipelineStage;
use AidingApp\Project\Models\Project;
use AidingApp\Project\Models\ProjectFile;
use AidingApp\Project\Models\ProjectMilestone;
use AidingApp\Project\Models\Scopes\ActivePipelineFirst;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\MediaCollections\Exceptions\DiskCannotBeAccessed;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\TemporaryDirectory;
use Throwable;

class DuplicateProject
{
    public function __invoke(Project $project, string $name): Project
    {
        $copiedMedia = [];

        try {
            return DB::transaction(function () use ($project, $name, &$copiedMedia): Project {
                $duplicate = $project->withoutRelations()->replicate(except: ['created_by_type', 'created_by_id', 'archived_at']);
                $duplicate->name = $name;
                $duplicate->save();

                $duplicate->managerUsers()->attach($project->managerUsers()->pluck('users.id'));
                $duplicate->managerDepartments()->attach($project->managerDepartments()->pluck('departments.id'));
                $duplicate->auditorUsers()->attach($project->auditorUsers()->pluck('users.id'));
                $duplicate->auditorDepartments()->attach($project->auditorDepartments()->pluck('departments.id'));
                $duplicate->guestContacts()->attach($project->guestContacts()->pluck('contacts.id'));
                $duplicate->guestOrganizations()->attach($project->guestOrganizations()->pluck('organizations.id'));

                $this->duplicatePipelines($project, $duplicate);
                $this->duplicateFiles($project, $duplicate, $copiedMedia);

                return $duplicate;
            });
        } catch (Throwable $exception) {
            foreach ($copiedMedia as $media) {
                app(Filesystem::class)->removeAllFiles($media);
            }

            throw $exception;
        }
    }

    /**
     * @param array<int, Media> $copiedMedia
     */
    private function duplicateFiles(Project $project, Project $duplicate, array &$copiedMedia): void
    {
        $project->files()->with('media')->eachById(function (ProjectFile $file) use ($duplicate, &$copiedMedia): void {
            $copiedFile = $file->withoutRelations()->replicate(except: ['created_by_id', 'last_updated_by_id']);
            $copiedFile->project()->associate($duplicate);
            $copiedFile->save();

            $media = $file->getFirstMedia('file');

            if ($media === null) {
                return;
            }

            $copyOfMedia = $media->replicate(except: ['uuid', 'model_type', 'model_id', 'created_by_type', 'created_by_id']);
            $copyOfMedia->model()->associate($copiedFile);
            $copyOfMedia->save();

            $copiedMedia[] = $copyOfMedia;

            $filesystem = app(Filesystem::class);
            $temporaryDirectory = TemporaryDirectory::create();

            try {
                $temporaryFile = $temporaryDirectory->path($media->file_name);
                $stream = $filesystem->getStream($media);

                if (! is_resource($stream)) {
                    throw DiskCannotBeAccessed::create($media->disk);
                }

                try {
                    throw_unless(file_put_contents($temporaryFile, $stream) === (int) $media->size, DiskCannotBeAccessed::create($media->disk));
                } finally {
                    fclose($stream);
                }

                throw_unless($filesystem->add($temporaryFile, $copyOfMedia), DiskCannotBeAccessed::create($copyOfMedia->disk));
            } finally {
                $temporaryDirectory->delete();
            }
        });
    }

    private function duplicatePipelines(Project $project, Project $duplicate): void
    {
        $pipelineCount = $project->pipelines()->withoutArchived()->count();
        $now = now();

        $project->pipelines()->withoutArchived()->tap(new ActivePipelineFirst())->lazy()->each(function (Pipeline $pipeline, int $index) use ($duplicate, $pipelineCount, $now): void {
            $copiedPipeline = $pipeline->replicate(except: ['created_by_id', 'last_updated_by_id']);
            $copiedPipeline->project()->associate($duplicate);
            // Copies would otherwise share a `created_at` second, so the active pipeline could change.
            $copiedPipeline->created_at = $now->copy()->subSeconds($pipelineCount - 1 - $index);
            $copiedPipeline->save();

            $this->duplicateStages($pipeline, $copiedPipeline, $this->duplicateMilestones($pipeline, $copiedPipeline));
        });
    }

    /**
     * @return array<string, string>
     */
    private function duplicateMilestones(Pipeline $pipeline, Pipeline $copiedPipeline): array
    {
        $milestoneIds = [];

        $pipeline->milestones()->withoutArchived()->eachById(function (ProjectMilestone $milestone) use ($copiedPipeline, &$milestoneIds): void {
            $copiedMilestone = $milestone->replicate(except: ['created_by_id']);
            $copiedMilestone->pipeline()->associate($copiedPipeline);
            $copiedMilestone->save();

            $milestoneIds[$milestone->getKey()] = $copiedMilestone->getKey();
        });

        return $milestoneIds;
    }

    /**
     * @param array<string, string> $milestoneIds
     */
    private function duplicateStages(Pipeline $pipeline, Pipeline $copiedPipeline, array $milestoneIds): void
    {
        $pipeline->stages()->withoutArchived()->eachById(function (PipelineStage $stage) use ($copiedPipeline, $milestoneIds): void {
            $copiedStage = $stage->replicate(except: ['created_by_id', 'last_updated_by_id']);
            $copiedStage->pipeline()->associate($copiedPipeline);
            $copiedStage->save();

            $this->duplicateTasks($stage, $copiedStage, $milestoneIds);
        });
    }

    /**
     * @param array<string, string> $milestoneIds
     */
    private function duplicateTasks(PipelineStage $stage, PipelineStage $copiedStage, array $milestoneIds): void
    {
        $stage->pipelineEntries()->withoutArchived()->eachById(function (PipelineEntry $task) use ($copiedStage, $milestoneIds): void {
            $copiedTask = $task->replicate(except: ['created_by']);
            $copiedTask->pipelineStage()->associate($copiedStage);
            $copiedTask->project_milestone_id = $task->project_milestone_id !== null
                ? ($milestoneIds[$task->project_milestone_id] ?? null)
                : null;

            Context::scope(fn () => $copiedTask->save(), hidden: ['skip_assignment_notifications' => true]);

            $copiedTask->assets()->attach($task->assets()->pluck('assets.id'));
            $copiedTask->serviceRequests()->attach($task->serviceRequests()->pluck('service_requests.id'));
        });
    }
}
