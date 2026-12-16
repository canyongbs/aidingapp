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

namespace AidingApp\Contact\Filament\Resources\OrganizationResource\Actions;

use Closure;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

class ConfirmDomainTransferAction
{
    /**
     * The dialog reads the conflicts from the page each time it renders, because Filament can keep using the action
     * instance it resolved when the dialog first opened, which would show a list that is out of date.
     *
     * @param Closure(): string $getOrganizationName
     * @param Closure(): array<int, array{domain: string, organization_id: string, organization_name: string, is_archived: bool}> $getConflicts
     * @param Closure(): bool $save Saves the organization after the user confirmed, returning false when the conflicts changed and need confirming again.
     */
    public static function make(Closure $getOrganizationName, Closure $getConflicts, Closure $save): Action
    {
        return Action::make('confirmDomainTransfer')
            ->requiresConfirmation()
            ->modalHeading(fn (): string => 'Reassign ' . Str::plural('Domain', count($getConflicts())) . '?')
            ->modalDescription(fn (): string => count($getConflicts()) > 1
                ? 'The following domains are already assigned to other organizations:'
                : 'This domain is already assigned to another organization:')
            ->modalContent(fn (): View => view('contact::filament.resources.organization-resource.actions.confirm-domain-transfer', [
                'conflicts' => $getConflicts(),
                'organizationName' => $getOrganizationName(),
            ]))
            ->modalSubmitActionLabel('Reassign and Save')
            ->modalCancelActionLabel('Cancel')
            ->action(function (Action $action) use ($save): void {
                // Halting keeps the dialog that was opened again with the changed conflicts.
                if (! $save()) {
                    $action->halt();
                }
            });
    }
}
