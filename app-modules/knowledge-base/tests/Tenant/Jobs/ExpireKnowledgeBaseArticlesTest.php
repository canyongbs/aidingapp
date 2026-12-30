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

use AidingApp\KnowledgeBase\Jobs\ExpireKnowledgeBaseArticles;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseStatus;
use AidingApp\KnowledgeBase\Models\Scopes\ExpiredStatusScope;
use AidingApp\KnowledgeBase\Notifications\KnowledgeBaseArticleExpired;
use App\Features\KnowledgeBaseArticleExpirationFeature;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;

$findExpiredStatus = fn (): KnowledgeBaseStatus => KnowledgeBaseStatus::query()->tap(new ExpiredStatusScope())->firstOrFail();

it('expires an article whose expiration date has passed and notifies its managers', function () use ($findExpiredStatus): void {
    $managers = User::factory()->count(2)->create();
    $expiresAt = now()->subMinute()->startOfSecond();
    $article = KnowledgeBaseItem::factory()
        ->hasAttached($managers, relationship: 'managers')
        ->create(['public' => true, 'expires_at' => $expiresAt]);

    $expiredStatus = $findExpiredStatus();

    expect($article->status_id)->not->toBe($expiredStatus->getKey())
        ->and($article->public)->toBeTrue();

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    $article->refresh();

    expect($article->status_id)->toBe($expiredStatus->getKey())
        ->and($article->public)->toBeFalse()
        ->and($article->expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString());

    Notification::assertSentTo(
        $managers,
        KnowledgeBaseArticleExpired::class,
        fn (KnowledgeBaseArticleExpired $notification): bool => $notification->knowledgeBaseItem->is($article)
            && $notification->expiresAt->equalTo($expiresAt),
    );
});

it('expires an article that has no managers without sending a notification', function () use ($findExpiredStatus): void {
    $article = KnowledgeBaseItem::factory()->create(['public' => true, 'expires_at' => now()->subMinute()]);

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->public)->toBeFalse()
        ->and($article->status_id)->toBe($findExpiredStatus()->getKey());

    Notification::assertNothingSent();
});

it('does not expire an article that is not due', function (?Closure $expiresAt): void {
    $manager = User::factory()->create();
    $article = KnowledgeBaseItem::factory()
        ->hasAttached($manager, relationship: 'managers')
        ->create(['public' => true, 'expires_at' => $expiresAt ? $expiresAt() : null]);

    $originalStatusId = $article->status_id;

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->status_id)->toBe($originalStatusId)
        ->and($article->public)->toBeTrue();

    Notification::assertNothingSent();
})->with([
    'no expiration date' => [null],
    'expiration date in the future' => [fn () => now()->addMinute()],
]);

it('does not expire a deleted article', function (): void {
    $article = KnowledgeBaseItem::factory()->create(['public' => true, 'expires_at' => now()->subMinute()]);
    $originalStatusId = $article->status_id;
    $article->delete();

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    $article = KnowledgeBaseItem::withTrashed()->findOrFail($article->getKey());

    expect($article->status_id)->toBe($originalStatusId)
        ->and($article->public)->toBeTrue();

    Notification::assertNothingSent();
});

it('does not notify again for an article that is already expired and internal', function () use ($findExpiredStatus): void {
    $manager = User::factory()->create();
    $article = KnowledgeBaseItem::factory()
        ->for($findExpiredStatus(), 'status')
        ->hasAttached($manager, relationship: 'managers')
        ->create(['public' => false, 'expires_at' => now()->subDay()]);

    $updatedAt = $article->updated_at;

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->updated_at->equalTo($updatedAt))->toBeTrue();

    Notification::assertNothingSent();
});

it('expires an article again when it is reactivated without changing its past expiration date', function () use ($findExpiredStatus): void {
    $manager = User::factory()->create();
    $article = KnowledgeBaseItem::factory()
        ->hasAttached($manager, relationship: 'managers')
        ->create(['public' => true, 'expires_at' => now()->subDay()]);

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->status_id)->toBe($findExpiredStatus()->getKey())
        ->and($article->public)->toBeFalse();

    $article->status()->associate(KnowledgeBaseStatus::factory()->create());
    $article->public = true;
    $article->save();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->status_id)->toBe($findExpiredStatus()->getKey())
        ->and($article->public)->toBeFalse();

    Notification::assertSentToTimes($manager, KnowledgeBaseArticleExpired::class, 2);
});

it('expires an article that has no status', function () use ($findExpiredStatus): void {
    $manager = User::factory()->create();
    $article = KnowledgeBaseItem::factory()
        ->hasAttached($manager, relationship: 'managers')
        ->create(['status_id' => null, 'public' => true, 'expires_at' => now()->subMinute()]);

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->status_id)->toBe($findExpiredStatus()->getKey())
        ->and($article->public)->toBeFalse();

    Notification::assertSentToTimes($manager, KnowledgeBaseArticleExpired::class, 1);
});

it('makes an article internal when it already has the expired status but is still public', function () use ($findExpiredStatus): void {
    $manager = User::factory()->create();
    $article = KnowledgeBaseItem::factory()
        ->for($findExpiredStatus(), 'status')
        ->hasAttached($manager, relationship: 'managers')
        ->create(['public' => true, 'expires_at' => now()->subMinute()]);

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->public)->toBeFalse()
        ->and($article->status_id)->toBe($findExpiredStatus()->getKey());

    Notification::assertSentToTimes($manager, KnowledgeBaseArticleExpired::class, 1);
});

it('reports a failure for one article and still expires the others', function () use ($findExpiredStatus): void {
    $failingArticle = KnowledgeBaseItem::factory()->create(['public' => true, 'expires_at' => now()->subMinutes(2)]);
    $article = KnowledgeBaseItem::factory()->create(['public' => true, 'expires_at' => now()->subMinute()]);

    $exception = new RuntimeException('Unable to expire the article.');

    KnowledgeBaseItem::saving(function (KnowledgeBaseItem $savingArticle) use ($failingArticle, $exception): void {
        if ($savingArticle->is($failingArticle)) {
            throw $exception;
        }
    });

    Exceptions::fake();
    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    Exceptions::assertReported(fn (RuntimeException $reported): bool => $reported === $exception);

    expect($failingArticle->refresh()->public)->toBeTrue()
        ->and($article->refresh()->public)->toBeFalse()
        ->and($article->status_id)->toBe($findExpiredStatus()->getKey());
});

it('stores the database notification for each manager when the article expires', function (): void {
    $manager = User::factory()->create();
    $article = KnowledgeBaseItem::factory()
        ->hasAttached($manager, relationship: 'managers')
        ->create(['public' => true, 'expires_at' => now()->subMinute()]);

    expect($manager->notifications()->count())->toBe(0);

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($manager->notifications()->where('type', KnowledgeBaseArticleExpired::class)->count())->toBe(1)
        ->and($article->refresh()->public)->toBeFalse();
});

it('leaves the article unchanged and retries it when the notification cannot be delivered', function (): void {
    $manager = User::factory()->create();
    $article = KnowledgeBaseItem::factory()
        ->hasAttached($manager, relationship: 'managers')
        ->create(['public' => true, 'expires_at' => now()->subMinute()]);
    $originalStatusId = $article->status_id;

    $exception = new RuntimeException('Unable to deliver the notification.');

    Event::listen(NotificationSending::class, function () use ($exception): void {
        throw $exception;
    });

    Exceptions::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    Exceptions::assertReported(fn (RuntimeException $reported): bool => $reported === $exception);

    expect($article->refresh()->status_id)->toBe($originalStatusId)
        ->and($article->public)->toBeTrue()
        ->and($manager->notifications()->count())->toBe(0);

    Event::forget(NotificationSending::class);

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->public)->toBeFalse()
        ->and($manager->notifications()->count())->toBe(1);
});

it('does nothing while the feature is inactive', function (): void {
    KnowledgeBaseArticleExpirationFeature::deactivate();

    $article = KnowledgeBaseItem::factory()->create(['public' => true, 'expires_at' => now()->subMinute()]);
    $originalStatusId = $article->status_id;

    Notification::fake();

    (new ExpireKnowledgeBaseArticles())->handle();

    expect($article->refresh()->status_id)->toBe($originalStatusId)
        ->and($article->public)->toBeTrue();
});
