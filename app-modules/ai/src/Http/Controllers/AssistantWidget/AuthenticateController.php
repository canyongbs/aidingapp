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

namespace AidingApp\Ai\Http\Controllers\AssistantWidget;

use AidingApp\Contact\Models\Contact;
use AidingApp\Portal\Actions\AuthenticatePortalContact;
use AidingApp\Portal\Models\PortalAuthentication;
use App\Http\Controllers\Controller;
use App\Rules\ValidAuthenticationCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthenticateController extends Controller
{
    /**
     * The authentication is looked up here rather than through route model binding so that a missing
     * (used, replaced or pruned) code is answered inside `AssistantWidgetCors`, which only adds its CORS
     * headers to responses from the routes it wraps. Without them, a widget embedded on another domain
     * couldn't read the response.
     */
    public function __invoke(
        Request $request,
        string $authentication,
        AuthenticatePortalContact $authenticatePortalContact,
    ): JsonResponse {
        $portalAuthentication = PortalAuthentication::query()->find($authentication);

        if (
            (! $portalAuthentication)
            || $portalAuthentication->isExpired()
            || (
                $portalAuthentication->educatable instanceof Contact
                && $portalAuthentication->educatable->isArchived()
            )
        ) {
            return response()->json(['is_expired' => true], 422);
        }

        $request->validate([
            'code' => ['required', 'integer', 'digits:6', new ValidAuthenticationCode($portalAuthentication)],
        ]);

        if (! $portalAuthentication->consume()) {
            return response()->json(['is_expired' => true], 422);
        }

        /** @var Contact $contact */
        $contact = $portalAuthentication->educatable;

        $authenticatePortalContact($contact);

        $token = $contact->createToken('knowledge-management-portal-access-token');

        return response()->json([
            'success' => true,
            'token' => $token->plainTextToken,
        ]);
    }
}
