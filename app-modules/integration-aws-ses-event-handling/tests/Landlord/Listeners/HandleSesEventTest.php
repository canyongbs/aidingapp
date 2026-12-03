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

use AidingApp\IntegrationAwsSesEventHandling\DataTransferObjects\SesEventData;
use AidingApp\IntegrationAwsSesEventHandling\Events\SesBounceEvent;
use AidingApp\IntegrationAwsSesEventHandling\Listeners\HandleSesBounceEvent;
use AidingApp\Notification\Enums\EmailMessageEventType;
use AidingApp\Notification\Models\EmailMessage;
use AidingApp\Webhook\Http\Middleware\VerifyAwsSnsRequest;
use App\Features\SesEventDeduplicationFeature;
use App\Models\Tenant;

use function Pest\Laravel\withHeaders;
use function Pest\Laravel\withoutMiddleware;
use function Tests\loadFixtureFromModule;

/**
 * @return array<string, mixed>
 */
$sesNotificationFor = function (Tenant $tenant, EmailMessage $emailMessage, string $event, string $snsMessageId = '22b80b92-fdea-4c2c-8f9d-bdfb0c7bf324'): array {
    $snsData = loadFixtureFromModule('integration-aws-ses-event-handling', 'sns-notification');
    $messageContent = loadFixtureFromModule('integration-aws-ses-event-handling', $event);
    data_set($messageContent, 'mail.tags.app_message_id.0', $emailMessage->getKey());
    data_set($messageContent, 'mail.tags.tenant_id.0', $tenant->getKey());
    $snsData['MessageId'] = $snsMessageId;
    $snsData['Message'] = json_encode($messageContent);

    return $snsData;
};

/**
 * TODO: Cleanup Task (ses-sqs): once the webhook route is deleted, move this file's tests off it: dispatch through
 * `DispatchSesEvent` with `SesEventData::createFromSnsEnvelope()` instead, and drop the `VerifyAwsSnsRequest` setup below.
 *
 * @param array<string, mixed> $snsData
 */
$postSesNotification = function (array $snsData): void {
    withHeaders([
        'x-amz-sns-message-type' => 'Notification',
        'x-amz-sns-message-id' => $snsData['MessageId'],
        'Content-Type' => 'text/plain; charset=UTF-8',
        'User-Agent' => 'Amazon Simple Notification Service Agent',
    ])->postJson(route('landlord.api.inbound.webhook.awsses'), $snsData)->assertOk();
};

beforeEach(function (): void {
    withoutMiddleware(VerifyAwsSnsRequest::class);
});

it('correctly handles the incoming SES event', function (string $event, EmailMessageEventType $eventType, string $expectedOccurredAt): void {
    /** @var Tenant $tenant */
    $tenant = Tenant::query()->first();

    $emailMessage = $tenant->execute(function () {
        return EmailMessage::factory()->create();
    });

    // And we receive some sort of SES event when attempting to deliver
    $snsData = loadFixtureFromModule('integration-aws-ses-event-handling', 'sns-notification');

    $messageContent = loadFixtureFromModule('integration-aws-ses-event-handling', $event);
    data_set($messageContent, 'mail.tags.app_message_id.0', $emailMessage->getKey());
    data_set($messageContent, 'mail.tags.tenant_id.0', $tenant->getKey());
    $snsData['Message'] = json_encode($messageContent);

    $tenant->execute(function () use ($emailMessage): void {
        expect($emailMessage->events()->count())->toBe(0);
    });

    $response = withHeaders(
        [
            'x-amz-sns-message-type' => 'Notification',
            'x-amz-sns-message-id' => '22b80b92-fdea-4c2c-8f9d-bdfb0c7bf324',
            'x-amz-sns-topic-arn' => 'arn:aws:sns:us-west-2:123456789012:MyTopic',
            'x-amz-sns-subscription-arn' => 'arn:aws:sns:us-west-2:123456789012:MyTopic:c9135db0-26c4-47ec-8998-413945fb5a96',
            'Content-Length' => '773',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Host' => 'example.com',
            'Connection' => 'Keep-Alive',
            'User-Agent' => 'Amazon Simple Notification Service Agent',
        ]
    )->postJson(
        route('landlord.api.inbound.webhook.awsses'),
        $snsData,
    );

    $response->assertOk();

    $tenant->execute(function () use ($emailMessage, $eventType, $expectedOccurredAt): void {
        // The email message should have the apppriate email message event created based on the event
        $emailMessage->refresh();

        expect($emailMessage->events()->count())->toBe(1);

        $event = $emailMessage->events()->first();

        expect($event->type)->toBe($eventType)
            ->and($event->occurred_at->format('Y-m-d H:i:s.v'))->toBe($expectedOccurredAt);
    });
})->with([
    'HandleSesBounceEvent' => [
        'Bounce',
        EmailMessageEventType::Bounce,
        '2017-08-05 00:41:02.669',
    ],
    'HandleSesClickEvent' => [
        'Click',
        EmailMessageEventType::Click,
        '2017-08-09 23:51:25.570',
    ],
    'HandleSesComplaintEvent' => [
        'Complaint',
        EmailMessageEventType::Complaint,
        '2017-08-05 00:41:02.669',
    ],
    'HandleSesDeliveryEvent' => [
        'Delivery',
        EmailMessageEventType::Delivery,
        '2016-10-19 23:21:04.133',
    ],
    'HandleSesDeliveryDelayEvent' => [
        'DeliveryDelay',
        EmailMessageEventType::DeliveryDelay,
        '2020-06-16 00:25:40.095',
    ],
    'HandleSesOpenEvent' => [
        'Open',
        EmailMessageEventType::Open,
        '2017-08-09 22:00:19.652',
    ],
    'HandleSesRejectEvent' => [
        'Reject',
        EmailMessageEventType::Reject,
        '2016-10-14 17:38:15.211',
    ],
    'HandleSesRenderingFailureEvent' => [
        'RenderingFailure',
        EmailMessageEventType::RenderingFailure,
        '2018-01-22 18:43:06.197',
    ],
    'HandleSesSendEvent' => [
        'Send',
        EmailMessageEventType::Send,
        '2016-10-14 05:02:16.645',
    ],
    'HandleSesSubscriptionEvent' => [
        'Subscription',
        EmailMessageEventType::Subscription,
        '2022-01-12 01:00:17.910',
    ],
]);

it('records repeated deliveries of the same SNS message once', function () use ($sesNotificationFor, $postSesNotification): void {
    $tenant = Tenant::query()->firstOrFail();

    $emailMessage = $tenant->execute(fn (): EmailMessage => EmailMessage::factory()->create());

    $snsData = $sesNotificationFor($tenant, $emailMessage, 'Bounce', 'sns-message');

    $postSesNotification($snsData);
    $postSesNotification($snsData);

    $tenant->execute(function () use ($emailMessage): void {
        expect($emailMessage->events()->sole()->sns_message_id)->toBe('sns-message');
    });
});

it('records a repeated delivery once when it reaches the listener', function () use ($sesNotificationFor): void {
    $tenant = Tenant::query()->firstOrFail();

    $tenant->execute(function () use ($tenant, $sesNotificationFor): void {
        $emailMessage = EmailMessage::factory()->create();

        $data = SesEventData::createFromSnsEnvelope($sesNotificationFor($tenant, $emailMessage, 'Bounce'));

        app(HandleSesBounceEvent::class)->handle(new SesBounceEvent($data, 'sns-message'));
        app(HandleSesBounceEvent::class)->handle(new SesBounceEvent($data, 'sns-message'));

        expect($emailMessage->events()->count())->toBe(1);
    });
});

it('records an event queued before SNS message ids were recorded', function () use ($sesNotificationFor): void {
    $tenant = Tenant::query()->firstOrFail();

    $tenant->execute(function () use ($tenant, $sesNotificationFor): void {
        $emailMessage = EmailMessage::factory()->create();

        $data = SesEventData::createFromSnsEnvelope($sesNotificationFor($tenant, $emailMessage, 'Bounce'));

        // Restores the event the way a worker unserializes a listener job queued before the property existed.
        $serialized = (new SesBounceEvent($data))->__serialize();
        unset($serialized['snsMessageId']);

        $event = (new ReflectionClass(SesBounceEvent::class))->newInstanceWithoutConstructor();
        $event->__unserialize($serialized);

        app(HandleSesBounceEvent::class)->handle($event);

        expect($emailMessage->events()->sole()->sns_message_id)->toBeNull();
    });
});

// TODO: Cleanup Task (ses-sqs): delete this test.
it('records the event without its SNS message id while deduplication is inactive', function () use ($postSesNotification, $sesNotificationFor): void {
    $tenant = Tenant::query()->firstOrFail();

    $emailMessage = $tenant->execute(function (): EmailMessage {
        SesEventDeduplicationFeature::deactivate();

        return EmailMessage::factory()->create();
    });

    $postSesNotification($sesNotificationFor($tenant, $emailMessage, 'Bounce', 'sns-message'));

    $tenant->execute(function () use ($emailMessage): void {
        expect($emailMessage->events()->sole()->sns_message_id)->toBeNull();
    });
});
