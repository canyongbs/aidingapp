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

namespace AidingApp\Department\Policies;

use AidingApp\Department\Models\Department;
use AidingApp\ServiceManagement\Models\Advisory;
use App\Models\Authenticatable;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class DepartmentPolicy
{
    public function viewAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.view-any',
            denyResponse: 'You do not have permission to view departments.'
        );
    }

    public function view(Authenticatable $authenticatable, Department $department): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.*.view',
            denyResponse: 'You do not have permission to view this department.'
        );
    }

    public function create(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.create',
            denyResponse: 'You do not have permission to create departments.'
        );
    }

    public function update(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.*.update',
            denyResponse: 'You do not have permission to update this department.'
        );
    }

    public function delete(Authenticatable $authenticatable, Department $department): Response
    {
        if ($this->isInUse($department)) {
            return Response::deny('The department cannot be deleted because it is associated with users or advisories.');
        }

        return $authenticatable->canOrElse(
            abilities: 'department.*.delete',
            denyResponse: 'You do not have permission to delete this department.'
        );
    }

    public function deleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.*.delete',
            denyResponse: 'You do not have permission to delete any department.'
        );
    }

    public function restore(Authenticatable $authenticatable, Department $department): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.*.restore',
            denyResponse: 'You do not have permission to restore this department.'
        );
    }

    public function restoreAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.*.restore',
            denyResponse: 'You do not have permission to restore any department.'
        );
    }

    public function forceDelete(Authenticatable $authenticatable, Department $department): Response
    {
        if ($this->isInUse($department)) {
            return Response::deny('The department cannot be deleted because it is associated with users or advisories.');
        }

        return $authenticatable->canOrElse(
            abilities: 'department.*.force-delete',
            denyResponse: 'You do not have permission to permanently delete this department.'
        );
    }

    public function forceDeleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'department.*.force-delete',
            denyResponse: 'You do not have permission to permanently delete any department.'
        );
    }

    protected function isInUse(Department $department): bool
    {
        $attributes = $department->getAttributes();

        $hasUsers = array_key_exists('has_users', $attributes)
            ? (bool) $department->getAttribute('has_users')
            : User::query()->withTrashed()->whereBelongsTo($department, 'department')->exists();

        if ($hasUsers) {
            return true;
        }

        return array_key_exists('has_assigned_advisories', $attributes)
            ? (bool) $department->getAttribute('has_assigned_advisories')
            : Advisory::query()->withTrashed()->whereBelongsTo($department, 'assignedDepartment')->exists();
    }
}
