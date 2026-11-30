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

namespace AidingApp\Portal\Actions;

use AidingApp\Contact\Models\Contact;
use AidingApp\Contact\Models\Organization;
use AidingApp\Portal\Enums\PortalType;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Notifications\AuthenticatePortalNotification;
use App\Support\AuthenticationCodeRateLimiter;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class RequestKnowledgeManagementPortalAuthentication
{
    public function __construct(
        private AuthenticationCodeRateLimiter $rateLimiter,
    ) {}

    /**
     * Sends a Knowledge Management Portal authentication code to the email address, either to sign in
     * an existing contact or to register a new contact for an organization whose domain matches.
     *
     * @return string The signed, relative URL the code must be submitted to.
     */
    public function __invoke(Contact | Organization $recipient, string $email, bool $isSpa = false): string
    {
        $contact = $recipient instanceof Contact ? $recipient : null;

        $scope = $contact
            ? 'km-portal'
            : 'km-portal-register:' . sha1(Str::lower($email));

        $this->rateLimiter->ensureCanRequestCode($recipient, $scope);

        if ($contact) {
            PortalAuthentication::invalidateExistingCodesFor($contact, PortalType::KnowledgeManagement);
        }

        $code = random_int(100000, 999999);

        $authentication = new PortalAuthentication();
        $authentication->portal_type = PortalType::KnowledgeManagement;
        $authentication->code = Hash::make((string) $code);

        if ($contact) {
            $authentication->educatable()->associate($contact);
        }

        $authentication->save();

        Notification::route(
            'mail',
            ! is_null($contact)
                ? [
                    $email => $contact->getAttributeValue($contact::displayNameKey()),
                ]
                : $email
        )
            ->notify(new AuthenticatePortalNotification($authentication, $code));

        $this->rateLimiter->recordCodeRequest($recipient, $scope);

        $route = (! is_null($contact))
            ? ($isSpa ? 'portal.authenticate' : 'api.portal.authenticate.embedded')
            : ($isSpa ? 'portal.register' : 'api.portal.authenticate.register.embedded');

        return URL::to(
            URL::signedRoute(
                name: $route,
                parameters: [
                    'authentication' => $authentication,
                    ...(is_null($contact) ? ['email' => $email] : []),
                ],
                absolute: false,
            )
        );
    }
}
