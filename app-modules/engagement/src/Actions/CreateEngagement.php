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

use AidingApp\Contact\Models\Contact;
use AidingApp\Engagement\DataTransferObjects\EngagementCreationData;
use AidingApp\Engagement\Models\Engagement;
use AidingApp\Engagement\Notifications\EngagementNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateEngagement
{
    public function execute(EngagementCreationData $data): Engagement
    {
        assert($data->recipient instanceof Model);

        $engagement = new Engagement();
        $engagement->user()->associate($data->user);
        $engagement->recipient()->associate($data->recipient);
        $engagement->channel = $data->channel;
        $engagement->subject = $data->subject;
        $engagement->body = $data->body;
        $engagement->scheduled_at = $data->scheduledAt;

        if (! $engagement->scheduled_at) {
            $engagement->dispatched_at = now();
        }

        DB::transaction(function () use ($data, $engagement): void {
            $engagement->save();

            if ($data->schema) {
                $data->schema->model($engagement)->saveRelationships();
            }

            if (! $engagement->scheduled_at) {
                $recipient = $engagement->recipient;

                assert($recipient instanceof Contact);

                $recipient->notify(new EngagementNotification($engagement)->afterCommit());
            }
        });

        return $engagement;
    }
}
