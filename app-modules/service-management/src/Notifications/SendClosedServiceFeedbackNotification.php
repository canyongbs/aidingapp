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

use AidingApp\Contact\Models\Contact;
use AidingApp\Notification\DataTransferObjects\NotificationResultData;
use AidingApp\Notification\Enums\NotificationChannel;
use AidingApp\Notification\Models\Contracts\CanBeNotified;
use AidingApp\Notification\Models\Contracts\Message;
use AidingApp\Notification\Notifications\Contracts\HasAfterSendHook;
use AidingApp\Notification\Notifications\Contracts\HasBeforeSendHook;
use AidingApp\Notification\Notifications\Contracts\HasOutboundMailCustomization;
use AidingApp\Notification\Notifications\Messages\MailMessage;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestTypeEmailTemplate;
use AidingApp\ServiceManagement\Notifications\Concerns\SetsServiceRequestEmailHeaders;
use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;

class SendClosedServiceFeedbackNotification extends Notification implements ShouldQueue, HasBeforeSendHook, HasAfterSendHook, HasOutboundMailCustomization
{
    use Queueable;
    use SetsServiceRequestEmailHeaders;

    protected bool $isReminder = false;

    public function __construct(
        protected ServiceRequest $serviceRequest,
        public ?ServiceRequestTypeEmailTemplate $emailTemplate,
    ) {
        $this->delay = 120;
        $this->afterCommit = true;
    }

    public function asReminder(): self
    {
        $this->isReminder = true;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $serviceRequest = ServiceRequest::query()->find($this->serviceRequest->getKey());

        if ($serviceRequest?->status?->classification !== SystemServiceRequestClassification::Closed) {
            return false;
        }

        if ($serviceRequest->respondent_id !== $notifiable->getKey()) {
            return false;
        }

        return ! $serviceRequest->feedback()->exists();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $template = $this->emailTemplate;
        $timezone = Tenant::current()->getTimezone();
        $mergeData = $this->serviceRequest->getTemplateMergeData($timezone, recipientName: $notifiable instanceof Contact ? $notifiable->{$notifiable::displayNameKey()} : null);

        $name = match ($notifiable::class) {
            Contact::class => $notifiable->first_name,
            default => '',
        };

        $subject = $template?->getSubject($mergeData)?->toHtml();
        $body = $template?->getBody(
            $mergeData,
            serviceRequestUrl: route('portal.service-request.show', $this->serviceRequest),
            feedbackUrl: route('feedback.service.request', $this->serviceRequest),
        )?->toHtml();

        $resolvedSubject = filled($subject) ? strip_tags($subject) : "Feedback survey for {$this->serviceRequest->service_request_number}";

        if ($this->isReminder) {
            $resolvedSubject = 'Reminder: ' . $resolvedSubject;
        }

        $message = MailMessage::make()
            ->subject($resolvedSubject);

        if (filled($body)) {
            return $message->content($body);
        }

        return $message
            ->greeting("Hi {$name},")
            ->line('To help us serve you better in the future, we’d love to hear about your experience with our support team.')
            ->action('Rate Service', route('feedback.service.request', $this->serviceRequest->id))
            ->line('We appreciate your time and we value your feedback!')
            ->salutation('Thank you.');
    }

    public function afterSend(
        AnonymousNotifiable|CanBeNotified $notifiable,
        Message $message,
        NotificationResultData $result
    ): void {
        if ($result->success) {
            $this->serviceRequest->updateQuietly([
                'survey_sent_at' => now(),
            ]);
        }

        $this->afterSendServiceRequestEmailThreading($notifiable, $message, $result);
    }

    public function beforeSend(AnonymousNotifiable|CanBeNotified $notifiable, Message $message, NotificationChannel $channel): void
    {
        $message->related()->associate($this->serviceRequest);
    }

    protected function getServiceRequest(): ServiceRequest
    {
        return $this->serviceRequest;
    }
}
