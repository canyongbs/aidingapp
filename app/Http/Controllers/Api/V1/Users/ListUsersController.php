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

namespace App\Http\Controllers\Api\V1\Users;

use App\Http\Resources\Api\V1\UserResource;
use App\Models\Scopes\OrderByFullName;
use App\Models\Scopes\WhereFullNameLike;
use App\Models\Scopes\WithoutAnyAdmin;
use App\Models\User;
use Dedoc\Scramble\Attributes\Example;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class ListUsersController
{
    /**
     * List users.
     *
     * @response AnonymousResourceCollection<LengthAwarePaginator<UserResource>>
     */
    #[Group('Users')]
    #[QueryParameter('filter[name]', description: 'Filter the results where the name partially matches the provided value.', type: 'string')]
    #[QueryParameter('filter[department]', description: 'Filter the results where the department name partially matches the provided value.', type: 'string')]
    #[QueryParameter('page[number]', description: 'Control which page of users is returned in the response.', type: 'int', default: 1)]
    #[QueryParameter('page[size]', description: 'Control how many users are returned in the response.', type: 'int', default: 30)]
    #[QueryParameter('sort', description: 'Control the order of users that are returned in the response. Ascending order is used by default, prepend the sort with `-` to sort descending.', type: 'string', default: 'name', examples: [
        'name' => new Example('name'),
        'email' => new Example('email'),
    ])]
    public function __invoke(): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', User::class);

        $sortByName = AllowedSort::callback('name', fn (Builder $query, bool $descending) => $query->tap(new OrderByFullName($descending ? 'desc' : 'asc')));

        return QueryBuilder::for(
            User::query()->tap(new WithoutAnyAdmin())->with(['roles', 'department', 'permissionsFromRoles', 'groups'])
        )
            ->allowedFilters(
                AllowedFilter::callback('name', fn (Builder $query, mixed $value) => $query->where(function (Builder $query) use ($value): void {
                    foreach (Arr::wrap($value) as $name) {
                        $query->orWhere(fn (Builder $query) => $query->tap(new WhereFullNameLike((string) $name)));
                    }
                })),
                AllowedFilter::partial('department', 'department.name'),
            )
            ->allowedSorts(
                $sortByName,
                AllowedSort::field('email'),
            )
            ->defaultSort($sortByName)
            ->jsonPaginate()
            ->toResourceCollection(UserResource::class);
    }
}
