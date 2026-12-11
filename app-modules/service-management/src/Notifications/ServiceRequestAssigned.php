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

namespace AidingApp\ServiceManagement\Notifications;

use AidingApp\Notification\Notifications\Channels\DatabaseChannel;
use AidingApp\Notification\Notifications\Channels\MailChannel;
use AidingApp\Notification\Notifications\Messages\MailMessage;
use AidingApp\ServiceManagement\Filament\Resources\ServiceRequests\ServiceRequestResource;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestTypeEmailTemplate;
use AidingApp\ServiceManagement\Notifications\Concerns\BuildsServiceRequestDatabaseNotificationContent;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Notification as BaseNotification;
use InvalidArgumentException;

class ServiceRequestAssigned extends BaseNotification implements ShouldQueueAfterCommit
{
    use BuildsServiceRequestDatabaseNotificationContent;
    use Queueable;

    /**
     * @param class-string $channel
     */
    public function __construct(
        public ServiceRequest $serviceRequest,
        public ?ServiceRequestTypeEmailTemplate $emailTemplate,
        public string $channel,
    ) {
        $this->afterCommit = true;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [match ($this->channel) {
            DatabaseChannel::class => 'database',
            MailChannel::class => 'mail',
            default => throw new InvalidArgumentException(
                "Unsupported notification channel: {$this->channel}"
            ),
        }];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $template = $this->emailTemplate;
        $timezone = $notifiable->getTimezone();
        $mergeData = $this->serviceRequest->getTemplateMergeData($timezone, recipientName: $notifiable->full_name);

        $subject = $template?->getSubject($mergeData)?->toHtml();
        $body = $template?->getBody(
            $mergeData,
            serviceRequestUrl: ServiceRequestResource::getUrl('view', ['record' => $this->serviceRequest]),
            feedbackUrl: route('feedback.service.request', $this->serviceRequest),
        )?->toHtml();

        $message = MailMessage::make()
            ->subject(filled($subject) ? strip_tags($subject) : "Service request {$this->serviceRequest->service_request_number} assigned to agent");

        if (filled($body)) {
            return $message->content($body);
        }

        return $message
            ->line("The service request {$this->serviceRequest->service_request_number} has been assigned to an agent.")
            ->action('View Service Request', ServiceRequestResource::getUrl('view', ['record' => $this->serviceRequest]));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $serviceRequestLink = $this->buildServiceRequestNumberLink($this->serviceRequest);
        $typeName = $this->buildServiceRequestTypeName($this->serviceRequest);
        $customerLink = $this->buildServiceRequestCustomerLink($this->serviceRequest);

        $assignee = $this->serviceRequest->assignedTo?->user;
        $assignedTo = $assignee?->is($notifiable) ? 'you' : e($assignee?->full_name);

        return Notification::make()
            ->success()
            ->title("Service request {$serviceRequestLink} ({$typeName}) for {$customerLink} has been assigned to {$assignedTo}.")
            ->getDatabaseMessage();
    }
}
