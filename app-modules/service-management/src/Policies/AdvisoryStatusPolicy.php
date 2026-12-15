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

namespace AidingApp\ServiceManagement\Policies;

use AidingApp\ServiceManagement\Models\AdvisoryStatus;
use App\Concerns\PerformsFeatureChecks;
use App\Enums\Feature;
use App\Models\Authenticatable;
use Filament\Support\Authorization\DenyResponse;
use Illuminate\Auth\Access\Response;

class AdvisoryStatusPolicy
{
    use PerformsFeatureChecks;

    public function before(Authenticatable $authenticatable): ?Response
    {
        if (! is_null($response = $this->hasFeatures())) {
            return $response;
        }

        return null;
    }

    public function viewAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.view-any',
            denyResponse: 'You do not have permission to view any advisory statuses.'
        );
    }

    public function view(Authenticatable $authenticatable, AdvisoryStatus $advisoryStatus): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.*.view',
            denyResponse: 'You do not have permission to view this advisory status.'
        );
    }

    public function create(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.create',
            denyResponse: 'You do not have permission to create any advisory statuses.'
        );
    }

    public function update(Authenticatable $authenticatable, AdvisoryStatus $advisoryStatus): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.*.update',
            denyResponse: 'You do not have permission to update this advisory status.'
        );
    }

    public function delete(Authenticatable $authenticatable, AdvisoryStatus $advisoryStatus): Response
    {
        if ($advisoryStatus->advisories()->exists()) {
            return DenyResponse::make(
                'advisory_status_has_advisories',
                message: function (int $failureCount, int $totalCount): string {
                    if ($failureCount === 1 && $totalCount === 1) {
                        return 'This advisory status cannot be deleted because it is associated with an advisory.';
                    }

                    if ($failureCount === $totalCount) {
                        return 'All of the selected advisory statuses cannot be deleted because they are associated with advisories.';
                    }

                    if ($failureCount === 1) {
                        return 'One of the selected advisory statuses cannot be deleted because it is associated with an advisory.';
                    }

                    return "{$failureCount} of the selected advisory statuses cannot be deleted because they are associated with advisories.";
                },
            );
        }

        return $authenticatable->canOrElse(
            abilities: 'settings.*.delete',
            denyResponse: 'You do not have permission to delete this advisory status.'
        );
    }

    public function deleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.*.delete',
            denyResponse: 'You do not have permission to delete any advisory status.'
        );
    }

    public function restore(Authenticatable $authenticatable, AdvisoryStatus $advisoryStatus): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.*.restore',
            denyResponse: 'You do not have permission to restore this advisory status.'
        );
    }

    public function restoreAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.*.restore',
            denyResponse: 'You do not have permission to restore any advisory status.'
        );
    }

    public function forceDelete(Authenticatable $authenticatable, AdvisoryStatus $advisoryStatus): Response
    {
        if ($advisoryStatus->advisories()->exists()) {
            return Response::deny('The advisory status cannot be deleted because it is associated with an advisory.');
        }

        return $authenticatable->canOrElse(
            abilities: 'settings.*.force-delete',
            denyResponse: 'You do not have permission to permanently delete this advisory status.'
        );
    }

    public function forceDeleteAny(Authenticatable $authenticatable): Response
    {
        return $authenticatable->canOrElse(
            abilities: 'settings.*.force-delete',
            denyResponse: 'You do not have permission to permanently delete any advisory status.'
        );
    }

    /**
     * @return array<Feature>
     */
    protected function requiredFeatures(): array
    {
        return [Feature::AdvisoryManagement];
    }
}
