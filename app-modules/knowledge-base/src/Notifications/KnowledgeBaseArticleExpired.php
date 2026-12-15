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

namespace AidingApp\KnowledgeBase\Notifications;

use AidingApp\KnowledgeBase\Filament\Resources\KnowledgeBaseItems\KnowledgeBaseItemResource;
use AidingApp\KnowledgeBase\Models\KnowledgeBaseItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class KnowledgeBaseArticleExpired extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public KnowledgeBaseItem $knowledgeBaseItem,
        public CarbonInterface $expiresAt,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        $url = e(KnowledgeBaseItemResource::getUrl('view', ['record' => $this->knowledgeBaseItem]));
        $title = e($this->knowledgeBaseItem->title);
        $expiresAt = e($this->expiresAt->copy()->setTimezone($notifiable->getTimezone())->format('M j, Y g:i a'));

        return FilamentNotification::make()
            ->warning()
            ->title("You’re the manager of <a href=\"{$url}\" target=\"_blank\" class=\"underline\">{$title}</a>, which was set to expire on {$expiresAt}. Its status is now Expired, and it has been removed from Public view and made Internal for review. To reactivate it, edit the article, select an active status, and update its view restriction from Internal to Public if needed.")
            ->getDatabaseMessage();
    }
}
