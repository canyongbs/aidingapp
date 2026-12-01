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

namespace AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal;

use AidingApp\Portal\Actions\FindPortalRegistrationOrganization;
use AidingApp\Portal\Actions\RequestKnowledgeManagementPortalAuthentication;
use AidingApp\Portal\Http\Requests\KnowledgeManagementPortalAuthenticationRequest;
use App\Actions\ResolveEducatableFromEmail;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class KnowledgeManagementPortalRequestAuthenticationController extends Controller
{
    public function __invoke(
        KnowledgeManagementPortalAuthenticationRequest $request,
        ResolveEducatableFromEmail $resolveEducatableFromEmail,
        FindPortalRegistrationOrganization $findPortalRegistrationOrganization,
        RequestKnowledgeManagementPortalAuthentication $requestAuthentication,
    ): JsonResponse {
        $email = $request->safe()->email;
        $isSpa = (bool) $request->safe()->isSpa;

        $educatable = $resolveEducatableFromEmail($email);

        if (! $educatable) {
            $organization = $findPortalRegistrationOrganization($email);

            if ($organization) {
                $authenticationUrl = $requestAuthentication($organization, $email, $isSpa);

                return response()->json([
                    'registrationAllowed' => true,
                    'message' => "We've sent an authentication code to {$email}.",
                    'authentication_url' => $authenticationUrl,
                ], 404);
            }

            throw ValidationException::withMessages([
                'email' => 'A contact with that email address could not be found. Please contact your system administrator.',
            ]);
        }

        $authenticationUrl = $requestAuthentication($educatable, $email, $isSpa);

        return response()->json([
            'message' => "We've sent an authentication code to {$email}.",
            'authentication_url' => $authenticationUrl,
        ]);
    }
}
