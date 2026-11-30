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

use AidingApp\Project\Models\Pipeline;
use AidingApp\Project\Models\ProjectMilestone;
use Illuminate\Database\UniqueConstraintViolationException;

it('does not allow two live milestones in the same pipeline with titles that differ only by case', function (): void {
    $pipeline = Pipeline::factory()->create();

    ProjectMilestone::factory()->for($pipeline)->create(['title' => 'Design Review']);

    expect(fn () => ProjectMilestone::factory()->for($pipeline)->create(['title' => 'DESIGN REVIEW']))
        ->toThrow(UniqueConstraintViolationException::class, 'project_milestones_title_unique');
});

it('allows milestones in different pipelines to share a title', function (): void {
    ProjectMilestone::factory()->for(Pipeline::factory())->create(['title' => 'Design Review']);

    $milestone = ProjectMilestone::factory()->for(Pipeline::factory())->create(['title' => 'Design Review']);

    expect($milestone->refresh()->title)->toBe('Design Review');
});

it('allows a live milestone to reuse the title of a soft-deleted milestone in the same pipeline', function (): void {
    $pipeline = Pipeline::factory()->create();

    ProjectMilestone::factory()->for($pipeline)->create(['title' => 'Design Review'])->delete();

    $milestone = ProjectMilestone::factory()->for($pipeline)->create(['title' => 'Design Review']);

    expect($milestone->refresh()->title)->toBe('Design Review');
});
