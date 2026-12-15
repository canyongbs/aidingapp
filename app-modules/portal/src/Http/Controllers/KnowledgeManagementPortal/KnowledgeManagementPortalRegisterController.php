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

use AidingApp\Ai\Settings\AiSupportAssistantSettings;
use AidingApp\Contact\Models\Contact;
use AidingApp\Contact\Models\ContactType;
use AidingApp\Portal\Actions\AuthenticatePortalContact;
use AidingApp\Portal\Actions\FindPortalRegistrationOrganization;
use AidingApp\Portal\Actions\ResolvePortalDisplayTimezone;
use AidingApp\Portal\Http\Requests\KnowledgeManagementPortalRegisterRequest;
use AidingApp\Portal\Models\PortalAuthentication;
use AidingApp\Portal\Settings\PortalSettings;
use App\Http\Controllers\Controller;
use App\Settings\LicenseSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class KnowledgeManagementPortalRegisterController extends Controller
{
    public function __invoke(
        KnowledgeManagementPortalRegisterRequest $request,
        PortalAuthentication $authentication,
        AuthenticatePortalContact $authenticatePortalContact,
    ): JsonResponse {
        if ($authentication->isExpired() || (! $authentication->consume())) {
            return response()->json([
                'is_expired' => true,
            ]);
        }

        $data = $request->validated();

        $attributes = [
            'email' => $data['email'],
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'full_name' => "{$data['first_name']} {$data['last_name']}",
            'preferred' => $data['preferred'] ?? null,
            'mobile' => $data['mobile'],
            'phone' => $data['phone'] ?? null,
        ];

        $archivedContact = Contact::query()
            ->onlyArchived()
            ->where('email', $data['email'])
            ->first();

        // Optional fields left blank keep the restored contact's existing values.
        $contact = $archivedContact?->fill(array_filter($attributes, filled(...))) ?? Contact::query()->make($attributes);

        $type = ContactType::resolveDefault();

        $organization = app(FindPortalRegistrationOrganization::class)($data['email']);

        if ($organization && blank($contact->organization_id)) {
            $contact->organization()->associate($organization);
        }

        if ($type instanceof ContactType && ! $archivedContact) {
            $contact->type()->associate($type);
        }

        try {
            $contact->getConnection()->transaction(fn () => $contact->save());
        } catch (UniqueConstraintViolationException) {
            // Another contact took this email after the request was validated.
            throw ValidationException::withMessages([
                'email' => KnowledgeManagementPortalRegisterRequest::EMAIL_IN_USE_MESSAGE,
            ]);
        }

        if ($archivedContact) {
            $contact->unarchive();
        }

        $authenticatePortalContact($contact);

        $token = $contact->createToken('knowledge-management-portal-access-token');

        $settings = resolve(PortalSettings::class);
        $addons = resolve(LicenseSettings::class)->data?->addons;

        $assistantEnabled = app(AiSupportAssistantSettings::class)->is_enabled && $settings->ai_support_assistant;

        return response()->json([
            'success' => true,
            'token' => $token->plainTextToken,
            'user' => auth('contact')->user(),
            'display_timezone' => app(ResolvePortalDisplayTimezone::class)(),
            'service_management_enabled' => $settings->knowledge_management_portal_service_management && $addons?->serviceManagement,
            'service_monitoring_enabled' => $addons?->serviceMonitoring,
            'advisory_management_enabled' => $addons?->advisoryManagement,
            'asset_management_enabled' => $addons?->assetManagement,
            'license_management_enabled' => $addons?->licenseManagement,
            'has_assets' => $contact->assetCheckIns()->exists() || $contact->assetCheckOuts()->exists(),
            'has_license' => $contact->productLicenses()->exists(),
            'assistant_enabled' => $assistantEnabled,
            'assistant_widget_loader_url' => $assistantEnabled
                ? url('widgets/assistant/' . json_decode(Storage::disk('public')->get('widgets/assistant/.vite/manifest.json'), true)['src/loader.js']['file'])
                : null,
            'assistant_widget_config_url' => $assistantEnabled
                ? route('widgets.assistant.api.config')
                : null,
        ]);
    }
}
