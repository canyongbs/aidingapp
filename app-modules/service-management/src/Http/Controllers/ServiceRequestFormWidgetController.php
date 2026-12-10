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

namespace AidingApp\ServiceManagement\Http\Controllers;

use AidingApp\Ai\Settings\AiClarificationSettings;
use AidingApp\Portal\Actions\GeneratePortalServiceRequestFormKitSchema;
use AidingApp\Portal\Actions\GenerateServiceRequestForm;
use AidingApp\Portal\Settings\PortalSettings;
use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestForm;
use App\Http\Controllers\Controller;
use Filament\Support\Colors\Color;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceRequestFormWidgetController extends Controller
{
    public function asset(Request $request, string $file): StreamedResponse
    {
        $path = "widgets/service-requests/forms/{$file}";

        $disk = Storage::disk('public');

        abort_if(! $disk->exists($path), 404, 'File not found.');

        $mimeType = $disk->mimeType($path);

        $stream = $disk->readStream($path);

        abort_if(is_null($stream), 404, 'File not found.');

        return response()->streamDownload(
            function () use ($stream): void {
                fpassthru($stream);
                fclose($stream);
            },
            $file,
            ['Content-Type' => $mimeType]
        );
    }

    public function preview(ServiceRequestForm $serviceRequestForm): JsonResponse
    {
        $type = $serviceRequestForm->type;

        $form = app(GenerateServiceRequestForm::class)->execute(
            $type,
            app(ResolveUploadsMediaCollectionForServiceRequest::class)(),
            shouldCombineFirstStepIfEnabled: true,
        );

        // The portal generates clarifying questions live, so the preview shows a placeholder in that step.
        if (app(AiClarificationSettings::class)->is_enabled && $type->is_ai_clarification_enabled) {
            $form->steps->last()->content = [
                'type' => 'doc',
                'content' => [
                    [
                        'type' => 'paragraph',
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => 'Clarifying questions will be generated here based on the details provided in the previous steps.',
                            ],
                        ],
                    ],
                ],
            ];
        }

        $portalSettings = app(PortalSettings::class);

        // Appearance is inherited from the portal settings. Those settings are nullable until
        // an admin configures them, so fall back to sensible defaults when unset. (PHPStan's
        // settings model treats them as non-null, hence the nullsafe ignores.)
        $primaryColor = $portalSettings->knowledge_management_portal_primary_color?->value ?? 'blue'; // @phpstan-ignore nullsafe.neverNull
        $rounding = $portalSettings->knowledge_management_portal_rounding?->value ?? 'md'; // @phpstan-ignore nullsafe.neverNull

        return response()->json(
            [
                // Service request forms belong to a type and no longer carry a meaningful
                // name, so it is not included in the preview.
                'description' => $serviceRequestForm->description,
                'is_authenticated' => false,
                'schema' => app(GeneratePortalServiceRequestFormKitSchema::class)($form),
                'primary_color' => collect(Color::all()[$primaryColor])
                    ->map(Color::convertToRgb(...))
                    ->map(fn (string $value): string => (string) str($value)->after('rgb(')->before(')'))
                    ->all(),
                'rounding' => $rounding,
            ],
        );
    }
}
