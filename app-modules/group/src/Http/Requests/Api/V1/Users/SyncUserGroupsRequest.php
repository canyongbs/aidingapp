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

namespace AidingApp\Group\Http\Requests\Api\V1\Users;

use AidingApp\Group\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class SyncUserGroupsRequest extends FormRequest
{
    /** @var Collection<int, Group>|null */
    protected ?Collection $resolvedGroups = null;

    public function authorize(): bool
    {
        $user = $this->route('user');
        assert($user instanceof User);
        abort_if($user->isAdmin(), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'groups' => ['present', 'array', 'max:100'],
            'groups.*' => ['string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateGroups($validator);
        });
    }

    /**
     * @return array<int, string>
     */
    public function getResolvedGroupIds(): array
    {
        return $this->resolvedGroups?->pluck('id')->all() ?? [];
    }

    protected function validateGroups(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $entries = $this->input('groups', []);

        if (empty($entries)) {
            $this->resolvedGroups = new Collection();

            return;
        }

        $idEntries = array_values(array_filter($entries, fn (string $entry): bool => Str::isUuid($entry)));
        $nameEntries = array_values(array_filter($entries, fn (string $entry): bool => ! Str::isUuid($entry)));

        $this->resolvedGroups = Group::query()
            ->withoutArchived()
            ->where(function (Builder $query) use ($idEntries, $nameEntries): void {
                if (! empty($idEntries)) {
                    $query->orWhereIn('id', $idEntries);
                }

                if (! empty($nameEntries)) {
                    $query->orWhereRaw(
                        'LOWER(name) IN (' . implode(',', array_fill(0, count($nameEntries), '?')) . ')',
                        array_map(fn (string $name): string => Str::lower($name), $nameEntries),
                    );
                }
            })
            ->get();

        $foundIds = $this->resolvedGroups->pluck('id')->map(fn (string $id): string => Str::lower($id))->all();
        $foundNames = $this->resolvedGroups->pluck('name')->map(fn (string $name): string => Str::lower($name))->all();

        foreach ($entries as $index => $entry) {
            $matched = Str::isUuid($entry)
                ? in_array(Str::lower($entry), $foundIds, true)
                : in_array(Str::lower($entry), $foundNames, true);

            if (! $matched) {
                $validator->errors()->add(
                    "groups.{$index}",
                    "The group '{$entry}' does not exist."
                );
            }
        }
    }
}
