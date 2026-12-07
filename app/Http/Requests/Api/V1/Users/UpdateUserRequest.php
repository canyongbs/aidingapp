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

namespace App\Http\Requests\Api\V1\Users;

use AidingApp\Department\Models\Department;
use App\Models\User;
use App\Rules\EmailNotInUseOrSoftDeleted;
use Illuminate\Database\Query\Expression;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    protected ?Department $resolvedDepartment = null;

    /**
     * Authorization runs before validation so unauthorized callers cannot probe
     * the data through validation messages.
     */
    public function authorize(): bool
    {
        $user = $this->route('user');

        assert($user instanceof User);

        Gate::authorize('viewAny', User::class);
        Gate::authorize('update', $user);

        abort_if($user->isAdmin(), 404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'email' => ['sometimes', 'required', 'email', 'max:255', new EmailNotInUseOrSoftDeleted($user instanceof User ? $user->getKey() : null)],
            'is_external' => ['sometimes', 'required', 'boolean'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'work_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'work_extension' => ['sometimes', 'nullable', 'integer'],
            'mobile' => ['sometimes', 'nullable', 'string', 'max:255'],
            'department' => ['sometimes', 'nullable', 'string', 'max:255'],
            'first_name' => ['sometimes', 'required', 'string', 'max:' . User::NAME_PART_MAX_LENGTH],
            'last_name' => ['sometimes', 'required', 'string', 'max:' . User::NAME_PART_MAX_LENGTH],
            'preferred_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'employee_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'student_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'school' => ['sometimes', 'nullable', 'string', 'max:255'],
            'academic_department' => ['sometimes', 'nullable', 'string', 'max:255'],
            'program' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'state' => ['sometimes', 'nullable', 'string', 'max:255'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:255'],
            'country' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->validateDepartment($validator);
        });
    }

    public function getResolvedDepartment(): ?Department
    {
        return $this->resolvedDepartment;
    }

    public function hasDepartmentInput(): bool
    {
        return $this->exists('department');
    }

    protected function validateDepartment(Validator $validator): void
    {
        if (! $this->hasDepartmentInput() || $validator->errors()->has('department')) {
            return;
        }

        $departmentName = $this->input('department');

        if (blank($departmentName)) {
            $this->resolvedDepartment = null;

            return;
        }

        $this->resolvedDepartment = Department::query()
            ->where(new Expression('lower(name)'), 'like', '%' . Str::lower((string) $departmentName) . '%')
            ->first();

        if (! $this->resolvedDepartment) {
            $validator->errors()->add(
                'department',
                'The specified department does not exist.'
            );
        }
    }
}
