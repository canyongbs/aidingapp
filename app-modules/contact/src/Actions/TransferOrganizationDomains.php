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

namespace AidingApp\Contact\Actions;

use AidingApp\Contact\Models\Organization;
use AidingApp\Contact\Support\OrganizationDomainsLock;
use AidingApp\Contact\Support\OrganizationEmailDomainLookup;
use Illuminate\Support\Collection;

class TransferOrganizationDomains
{
    private const int HOLDER_CHUNK_SIZE = 500;

    public function __construct(
        protected OrganizationEmailDomainLookup $domainLookup,
        protected OrganizationDomainsLock $domainsLock,
    ) {}

    /**
     * Removes the given domains from every other organization holding them, archived or not, so that the given
     * organization can be saved with them. Must run inside a transaction, before the given organization is saved.
     *
     * @param array<int, string> $domains
     */
    public function __invoke(Organization $organization, array $domains): void
    {
        $this->domainsLock->acquire();

        $conflicts = $this->domainLookup->heldDomains($domains, $organization);

        if ($conflicts->isEmpty()) {
            return;
        }

        $transferredDomainsByHolder = $conflicts
            ->groupBy('organization_id')
            ->map(fn (Collection $holderConflicts): array => $holderConflicts->pluck('domain')->all());

        // Holders are updated in chunks so a large request does not hydrate every holder at once.
        $transferredDomainsByHolder->keys()->chunk(self::HOLDER_CHUNK_SIZE)->each(
            fn (Collection $holderIds) => Organization::query()
                ->whereKey($holderIds->all())
                ->get()
                ->each(function (Organization $holder) use ($transferredDomainsByHolder): void {
                    $transferredDomains = $transferredDomainsByHolder->get($holder->getKey(), []);

                    $remainingDomains = collect($holder->domains ?? [])
                        ->reject(fn (array $domain): bool => in_array($domain['domain'] ?? null, $transferredDomains, true))
                        ->values()
                        ->all();

                    $holder->domains = filled($remainingDomains) ? $remainingDomains : null;
                    $holder->save();
                }),
        );
    }
}
