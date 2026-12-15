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

use AidingApp\ServiceManagement\Http\Controllers\RevealServiceRequestSecretController;
use AidingApp\ServiceManagement\Http\Controllers\ServiceRequestFormPreviewController;
use AidingApp\ServiceManagement\Http\Controllers\ServiceRequestFormWidgetController;
use AidingApp\ServiceManagement\Http\Controllers\ServiceRequestMediaDownloadController;
use AidingApp\ServiceManagement\Http\Controllers\StoreServiceRequestSecretController;
use AidingApp\ServiceManagement\Http\Middleware\EnsureServiceManagementFeatureIsActive;
use AidingApp\ServiceManagement\Http\Middleware\FeedbackManagementIsOn;
use AidingApp\ServiceManagement\Http\Middleware\ServiceRequestTypeFeedbackIsOn;
use AidingApp\ServiceManagement\Livewire\RenderServiceRequestFeedbackForm;
use Illuminate\Support\Facades\Route;

Route::middleware('web')
    ->prefix('service-request-forms')
    ->name('service-request-forms.')
    ->group(function (): void {
        Route::middleware(['auth', EnsureServiceManagementFeatureIsActive::class])
            ->group(function (): void {
                Route::get('/{serviceRequestForm}/preview', ServiceRequestFormPreviewController::class)
                    ->name('preview');

                Route::get('/{serviceRequestForm}/preview-entry', [ServiceRequestFormWidgetController::class, 'preview'])
                    ->name('preview-entry');
            });
    });

Route::get('/service-requests/{serviceRequest}/feedback/', RenderServiceRequestFeedbackForm::class)
    ->middleware(['web', FeedbackManagementIsOn::class, ServiceRequestTypeFeedbackIsOn::class])
    ->name('feedback.service.request');

Route::middleware(['web', 'auth'])
    ->get('/service-request/media/{media}/download', ServiceRequestMediaDownloadController::class)
    ->name('service-request.media.download');

Route::middleware(['web', 'auth', EnsureServiceManagementFeatureIsActive::class, 'throttle:staff-service-request-secrets'])
    ->post('/service-request/store-secret', StoreServiceRequestSecretController::class)
    ->name('service-request.store-secret');

Route::middleware(['web', 'auth', EnsureServiceManagementFeatureIsActive::class, 'throttle:staff-service-request-secrets'])
    ->post('/service-request/reveal-secret', RevealServiceRequestSecretController::class)
    ->name('service-request.reveal-secret');
