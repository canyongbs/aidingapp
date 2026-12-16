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

namespace AidingApp\Contact\Support;

use AidingApp\Contact\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrganizationEmailDomainLookup
{
    private const string NORMALIZED_DOMAIN_SQL_TEMPLATE = <<<'SQL'
        LOWER(
            regexp_replace(
                regexp_replace(
                    regexp_replace(
                        regexp_replace(trim({value}), '^https?://', '', 'i'),
                        '/.*$',
                        ''
                    ),
                    ':[0-9]+$',
                    ''
                ),
                '^www\.',
                '',
                'i'
            )
        )
        SQL;

    public function find(
        string $email,
        ?Organization $organization = null,
        bool $requireContactGenerationEnabled = false,
    ): ?Organization {
        $emailDomain = $this->extractEmailDomain($email);

        if ($emailDomain === null) {
            return null;
        }

        $normalizedDomain = $this->normalizedDomainSql("elem->>'domain'");

        return Organization::query()
            ->withoutArchived()
            ->when($organization, fn (Builder $query) => $query->whereKey($organization->getKey()))
            ->when($requireContactGenerationEnabled, fn (Builder $query) => $query->where('is_contact_generation_enabled', true))
            ->whereRaw(
                "EXISTS (
                    SELECT 1
                    FROM jsonb_array_elements(domains) AS elem
                    WHERE {$normalizedDomain} = ?
                )",
                [$emailDomain],
            )
            ->first();
    }

    /**
     * @return array<string, true>
     */
    public function domainSet(?Organization $organization = null): array
    {
        $domains = Organization::query()
            ->withoutArchived()
            ->when($organization, fn (Builder $query) => $query->whereKey($organization->getKey()))
            ->crossJoin(DB::raw('jsonb_array_elements(domains) AS elem'))
            ->selectRaw($this->normalizedDomainSql("elem->>'domain'") . ' AS normalized_domain')
            ->distinct()
            ->pluck('normalized_domain');

        $domainSet = [];

        foreach ($domains as $domain) {
            if (is_string($domain) && filled($domain)) {
                $domainSet[$domain] = true;
            }
        }

        return $domainSet;
    }

    /**
     * Lists the stored domains, on organizations other than the given one, that match any of the given domains.
     * Archived organizations are included because they still hold their domains.
     *
     * @param array<int, string> $domains
     *
     * @return Collection<int, array{domain: string, organization_id: string, organization_name: string, is_archived: bool}>
     */
    public function heldDomains(array $domains, ?Organization $ignore = null): Collection
    {
        if (blank($domains)) {
            return collect();
        }

        $storedDomain = $this->normalizedDomainSql("elem->>'domain'");
        $givenDomain = $this->normalizedDomainSql('given.value');

        return Organization::query()
            ->when($ignore?->exists, fn (Builder $query) => $query->whereKeyNot($ignore?->getKey()))
            ->crossJoin(DB::raw('jsonb_array_elements(domains) AS elem'))
            ->whereRaw(
                "{$storedDomain} IN (SELECT {$givenDomain} FROM jsonb_array_elements_text(?::jsonb) AS given)",
                [json_encode(array_values($domains))],
            )
            ->orderBy('name')
            ->orderByRaw("elem->>'domain'")
            ->toBase()
            ->select(['organizations.id', 'organizations.name', 'organizations.archived_at'])
            ->selectRaw("elem->>'domain' AS domain")
            ->get()
            ->map(fn (object $row): array => [
                'domain' => (string) $row->domain,
                'organization_id' => (string) $row->id,
                'organization_name' => (string) $row->name,
                'is_archived' => $row->archived_at !== null,
            ])
            ->values();
    }

    public function extractEmailDomain(string $email): ?string
    {
        if (! Str::contains($email, '@')) {
            return null;
        }

        $emailDomain = Str::afterLast($email, '@');

        if (blank($emailDomain)) {
            return null;
        }

        return Str::lower($emailDomain);
    }

    /**
     * Wraps the SQL expression in the normalization used to compare organization domains.
     */
    public function normalizedDomainSql(string $expression): string
    {
        return str_replace('{value}', $expression, self::NORMALIZED_DOMAIN_SQL_TEMPLATE);
    }
}
