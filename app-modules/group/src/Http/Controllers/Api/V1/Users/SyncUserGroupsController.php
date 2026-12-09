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

namespace AidingApp\Group\Http\Controllers\Api\V1\Users;

use AidingApp\Group\Http\Requests\Api\V1\Users\SyncUserGroupsRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group as ApiGroup;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

class SyncUserGroupsController
{
    /**
     * Sync a user's groups.
     *
     * Replaces the user's groups with the provided `groups`. Each entry may be a group name
     * (matched case-insensitively) or a group id. An empty array removes all of the user's groups.
     *
     * @response UserResource
     */
    #[ApiGroup('Users')]
    public function __invoke(SyncUserGroupsRequest $request, User $user): JsonResource
    {
        Gate::authorize('update', $user);

        $user->groups()->sync($request->getResolvedGroupIds());

        $user->load(['roles', 'department', 'permissionsFromRoles', 'groups']);

        return $user->toResource(UserResource::class);
    }
}
