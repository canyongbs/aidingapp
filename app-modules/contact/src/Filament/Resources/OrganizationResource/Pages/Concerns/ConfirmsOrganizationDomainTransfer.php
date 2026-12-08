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

namespace AidingApp\Contact\Filament\Resources\OrganizationResource\Pages\Concerns;

use AidingApp\Contact\Actions\TransferOrganizationDomains;
use AidingApp\Contact\Filament\Resources\OrganizationResource\Actions\ConfirmDomainTransferAction;
use AidingApp\Contact\Models\Organization;
use AidingApp\Contact\Support\OrganizationEmailDomainLookup;
use Filament\Actions\Action;

trait ConfirmsOrganizationDomainTransfer
{
    /**
     * Only true while the save that follows the user confirming the move runs.
     */
    public bool $hasConfirmedDomainTransfer = false;

    /**
     * The conflicts the dialog currently shows.
     *
     * @var array<int, array{domain: string, organization_id: string, organization_name: string, is_archived: bool}>
     */
    public array $domainTransferConflicts = [];

    protected bool $isAwaitingDomainTransferConfirmation = false;

    public function confirmDomainTransferAction(): Action
    {
        return ConfirmDomainTransferAction::make(
            getOrganizationName: function (): string {
                $name = $this->data['name'];

                assert(is_string($name));

                return $name;
            },
            getConflicts: fn (): array => $this->domainTransferConflicts,
            save: function (): bool {
                $this->hasConfirmedDomainTransfer = true;
                $this->isAwaitingDomainTransferConfirmation = false;

                try {
                    $this->saveWithConfirmedDomainTransfer();
                } finally {
                    $this->hasConfirmedDomainTransfer = false;
                }

                return ! $this->isAwaitingDomainTransferConfirmation;
            },
        );
    }

    abstract protected function saveWithConfirmedDomainTransfer(): void;

    /**
     * Runs after validation, inside the page's transaction and while the domains lock is held. Asks the user to confirm
     * moving domains held by other organizations, and moves them once the conflicts they confirmed are still current.
     */
    protected function transferDomains(Organization $organization): void
    {
        $domainItems = $this->data['domains'] ?? [];

        assert(is_array($domainItems));

        $domains = collect($domainItems)
            ->pluck('domain')
            ->filter(fn (mixed $domain): bool => is_string($domain) && filled($domain))
            ->values()
            ->all();

        // The record was loaded before the lock was taken, and changes made to its domains since then would be hidden from the dirty check.
        if ($domains !== [] && $organization->exists) {
            $organization->refresh();
        }

        $conflicts = app(OrganizationEmailDomainLookup::class)->heldDomains($domains, $organization)->all();

        if ($conflicts === []) {
            return;
        }

        $confirmedConflicts = $this->hasConfirmedDomainTransfer
            ? $this->getMountedAction()?->getArguments()['conflicts'] ?? null
            : null;

        // Another save may have moved a domain since the user confirmed, so confirming again shows the current list.
        if ($conflicts !== $confirmedConflicts) {
            $this->isAwaitingDomainTransferConfirmation = true;

            $this->domainTransferConflicts = $conflicts;

            $this->replaceMountedAction('confirmDomainTransfer', ['conflicts' => $conflicts]);

            // The dialog being replaced is already open at the same position, so Filament would not render it again.
            if ($this->hasConfirmedDomainTransfer) {
                $this->forceRender();
            }

            $this->halt(shouldRollbackDatabaseTransaction: true);
        }

        app(TransferOrganizationDomains::class)($organization, $domains);
    }
}
