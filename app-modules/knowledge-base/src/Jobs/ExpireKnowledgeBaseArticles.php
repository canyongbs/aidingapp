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

namespace AidingApp\KnowledgeBase\Jobs;

use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseStatus;
use AidingApp\KnowledgeBase\Models\Scopes\ExpiredStatusScope;
use AidingApp\KnowledgeBase\Notifications\KnowledgeBaseArticleExpired;
use App\Features\KnowledgeBaseArticleExpirationFeature;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

class ExpireKnowledgeBaseArticles implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 600;

    public function handle(): void
    {
        if (! KnowledgeBaseArticleExpirationFeature::active()) {
            return;
        }

        $expiredStatus = KnowledgeBaseStatus::query()->tap(new ExpiredStatusScope())->firstOrFail();

        KnowledgeBaseItem::query()
            ->tap(fn (Builder $query) => $this->whereDueToExpire($query, $expiredStatus))
            ->eachById(function (KnowledgeBaseItem $article) use ($expiredStatus): void {
                try {
                    $this->expire($article, $expiredStatus);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }, 100);
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping(Tenant::current()->id))->dontRelease()->expireAfter($this->timeout)];
    }

    protected function expire(KnowledgeBaseItem $article, KnowledgeBaseStatus $expiredStatus): void
    {
        DB::transaction(function () use ($article, $expiredStatus): void {
            $lockedArticle = KnowledgeBaseItem::query()
                ->whereKey($article)
                ->tap(fn (Builder $query) => $this->whereDueToExpire($query, $expiredStatus))
                ->lockForUpdate()
                ->first();

            if (! $lockedArticle) {
                return;
            }

            $lockedArticle->status()->associate($expiredStatus);
            $lockedArticle->public = false;
            $lockedArticle->save();

            // Delivered inside the transaction so the managers are notified if, and only if, the article expires.
            Notification::sendNow($lockedArticle->managers, new KnowledgeBaseArticleExpired($lockedArticle, $lockedArticle->expires_at));
        });
    }

    protected function whereDueToExpire(Builder $query, KnowledgeBaseStatus $expiredStatus): void
    {
        $query
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->where(fn (Builder $query) => $query
                ->whereNull('status_id')
                ->orWhere('status_id', '!=', $expiredStatus->getKey())
                ->orWhere('public', true));
    }
}
