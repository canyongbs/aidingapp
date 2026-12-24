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

namespace AidingApp\Engagement\Actions;

use AidingApp\Engagement\DataTransferObjects\EngagementCreationData;
use AidingApp\Engagement\Jobs\CreateBatchedEngagement;
use AidingApp\Engagement\Models\EngagementBatch;
use AidingApp\Engagement\Notifications\EngagementBatchFinishedNotification;
use AidingApp\Engagement\Notifications\EngagementBatchStartedNotification;
use AidingApp\Notification\Models\Contracts\CanBeNotified;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Throwable;

class CreateEngagementBatch
{
    public function execute(EngagementCreationData $data): void
    {
        $engagementBatch = new EngagementBatch();
        $engagementBatch->user()->associate($data->user);
        $engagementBatch->channel = $data->channel;
        $engagementBatch->subject = $data->subject;
        $engagementBatch->scheduled_at = $data->scheduledAt;
        $engagementBatch->total_engagements = $data->recipient->count();
        $engagementBatch->processed_engagements = 0;
        $engagementBatch->successful_engagements = 0;
        $engagementBatch->body = $data->body;

        DB::transaction(function () use ($engagementBatch, $data): void {
            $engagementBatch->save();

            if ($data->schema) {
                $data->schema->model($engagementBatch)->saveRelationships();
            }
        });

        try {
            $batch = Bus::batch([
                ...blank($data->scheduledAt) ? [fn () => $engagementBatch->user->notify(new EngagementBatchStartedNotification($engagementBatch))] : [],
                ...$data->recipient
                    ->map(function (Model $recipient) use ($engagementBatch): CreateBatchedEngagement {
                        assert($recipient instanceof CanBeNotified);

                        return new CreateBatchedEngagement($engagementBatch, $recipient);
                    })
                    ->all(),
            ])
                ->name("Bulk Engagement {$engagementBatch->getKey()}")
                ->finally(function () use ($engagementBatch): void {
                    if ($engagementBatch->scheduled_at) {
                        return;
                    }

                    $engagementBatch->refresh();

                    $engagementBatch->user->notify(new EngagementBatchFinishedNotification($engagementBatch));
                })
                ->allowFailures()
                ->dispatch();

            $engagementBatch->identifier = $batch->id;
            $engagementBatch->save();
        } catch (Throwable $exception) {
            $engagementBatch->delete();

            throw $exception;
        }
    }
}
