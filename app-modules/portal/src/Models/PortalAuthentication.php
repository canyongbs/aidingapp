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

namespace AidingApp\Portal\Models;

use AidingApp\Portal\Database\Factories\PortalAuthenticationFactory;
use AidingApp\Portal\Enums\PortalType;
use App\Models\Attributes\NoPermissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property Carbon|null $created_at
 *
 * @mixin IdeHelperPortalAuthentication
 */
#[NoPermissions]
class PortalAuthentication extends Model
{
    use HasVersion4Uuids;
    use UsesTenantConnection;
    use MassPrunable;

    /** @use HasFactory<PortalAuthenticationFactory> */
    use HasFactory;

    protected $casts = [
        'portal_type' => PortalType::class,
    ];

    public function isExpired(): bool
    {
        return $this->created_at->addDay()->isPast();
    }

    /**
     * Uses up the code once it has been accepted, so it can't be accepted again. The delete is
     * atomic, so of two requests racing with the same code only one gets `true`.
     */
    public function consume(): bool
    {
        return static::query()->whereKey($this->getKey())->delete() === 1;
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('created_at', '<', now()->subMonthNoOverflow());
    }

    /**
     * Invalidate any prior, still-live authentication codes for the given
     * educatable so a newly minted code is the only one that can be used.
     */
    public static function invalidateExistingCodesFor(Model $educatable, PortalType $portalType): void
    {
        static::query()
            ->where('portal_type', $portalType)
            ->whereMorphedTo('educatable', $educatable)
            ->delete();
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function educatable(): MorphTo
    {
        return $this->morphTo();
    }
}
