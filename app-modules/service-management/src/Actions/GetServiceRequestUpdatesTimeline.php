<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

namespace AidingApp\ServiceManagement\Actions;

use AidingApp\Ai\Models\AiAssistant;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Settings\DisplaySettings;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Vite;

class GetServiceRequestUpdatesTimeline
{
    /**
     * @return array{aiAvatarUrl: ?string, hasEarlierUpdates: bool, timezone: string, updatesCount: int, updatesByDate: Collection<string, EloquentCollection<int, ServiceRequestUpdate>>}
     */
    public function __invoke(ServiceRequest $serviceRequest, int $limit): array
    {
        $timezone = app(DisplaySettings::class)->getTimezone();

        $updatesCount = $serviceRequest->serviceRequestUpdates()->count();

        $updates = $serviceRequest
            ->serviceRequestUpdates()
            ->with([
                'createdBy' => function (MorphTo $relation): void {
                    $relation->withTrashed();
                },
                'media',
            ])
            ->latest()
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse();

        return [
            'aiAvatarUrl' => $updates->contains(fn (ServiceRequestUpdate $update): bool => $update->createdBy instanceof ServiceRequest)
                ? $this->getAiAvatarUrl()
                : null,
            'hasEarlierUpdates' => $updatesCount > $updates->count(),
            'timezone' => $timezone,
            'updatesCount' => $updatesCount,
            'updatesByDate' => $updates->groupBy(
                fn (ServiceRequestUpdate $update): string => $update->created_at->copy()->setTimezone($timezone)->toDateString(),
            ),
        ];
    }

    protected function getAiAvatarUrl(): string
    {
        return AiAssistant::query()->where('is_default', true)->first()
            ?->getFirstTemporaryUrl(now()->addHour(), 'avatar', 'avatar-height-250px') ?: Vite::asset('resources/images/canyon-ai-headshot.jpg');
    }
}
