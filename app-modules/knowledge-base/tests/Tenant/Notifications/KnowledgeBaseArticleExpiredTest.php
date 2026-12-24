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

use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\KnowledgeBaseItemResource;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use AidingApp\KnowledgeBase\Notifications\KnowledgeBaseArticleExpired;
use App\Models\User;

it('links the article and shows the expiration date in the manager\'s timezone', function (): void {
    $manager = User::factory()->create(['timezone' => 'America/New_York']);
    $article = KnowledgeBaseItem::factory()->create([
        'title' => 'Reset <your> password',
        'expires_at' => '2026-12-15 15:30:00',
    ]);

    $title = (new KnowledgeBaseArticleExpired($article, $article->expires_at))->toDatabase($manager)['title'];

    $url = e(KnowledgeBaseItemResource::getUrl('view', ['record' => $article]));

    expect($title)->toBe(
        "You’re the manager of <a href=\"{$url}\" target=\"_blank\" class=\"underline\">Reset &lt;your&gt; password</a>, which was set to expire on Dec 15, 2026 10:30 am. Its status is now Expired, and it has been removed from Public view and made Internal for review. To reactivate it, edit the article, select an active status, and update its view restriction from Internal to Public if needed."
    );
});

it('shows the expiration date the article expired with, even if it changes before delivery', function (): void {
    $manager = User::factory()->create(['timezone' => 'UTC']);
    $article = KnowledgeBaseItem::factory()->create(['expires_at' => '2026-12-15 15:30:00']);

    $notification = new KnowledgeBaseArticleExpired($article, $article->expires_at);

    $article->update(['expires_at' => null]);

    expect($notification->toDatabase($manager)['title'])->toContain('which was set to expire on Dec 15, 2026 3:30 pm.');
});
