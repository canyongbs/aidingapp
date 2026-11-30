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

use AidingApp\Portal\Http\Controllers\EmployeeSelfServiceController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalAuthenticateController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalRegisterController;
use AidingApp\Portal\Http\Middleware\EnsureKnowledgeBasePortalUrlIsCanonical;
use AidingApp\Portal\Http\Middleware\EnsureKnowledgeManagementPortalIsEmbeddableAndAuthorized;
use AidingApp\Portal\Http\Middleware\EnsureKnowledgeManagementPortalIsEnabled;
use AidingApp\Portal\Livewire\RenderKnowledgeManagementPortal;
use App\Http\Middleware\TrackContactPresence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::get('/portals/knowledge-management/{any?}', function (?string $any = null): RedirectResponse {
    $url = $any ? '/portal/' . $any : '/portal';

    return redirect($url, 301);
})->where('any', '.*');

Route::get('/employee-self-service', EmployeeSelfServiceController::class)
    ->middleware(['web', 'auth', 'signed'])
    ->name('employee-self-service');

Route::prefix('portal')
    ->name('portal.')
    ->middleware([
        'web',
        EnsureFrontendRequestsAreStateful::class,
        TrackContactPresence::class,
    ])
    ->group(function (): void {
        Route::middleware([
            EnsureKnowledgeManagementPortalIsEnabled::class,
            EnsureKnowledgeManagementPortalIsEmbeddableAndAuthorized::class,
        ])->group(function (): void {
            // A code that was already used, replaced by a newer one or pruned no longer exists, so tell the
            // client it can't be used rather than returning a 404 it doesn't understand.
            Route::post('/authenticate/{authentication}', KnowledgeManagementPortalAuthenticateController::class)
                ->middleware(['signed:relative', 'throttle:authentication-code-verify', EnsureFrontendRequestsAreStateful::class])
                ->missing(fn (): JsonResponse => response()->json(['is_expired' => true]))
                ->name('authenticate');

            Route::post('/register/{authentication}', KnowledgeManagementPortalRegisterController::class)
                ->middleware(['signed:relative', 'throttle:authentication-code-verify', EnsureFrontendRequestsAreStateful::class])
                ->missing(fn (): JsonResponse => response()->json(['is_expired' => true]))
                ->name('register');

            Route::get('/', RenderKnowledgeManagementPortal::class)
                ->name('show');
            Route::get('/categories/{category}', RenderKnowledgeManagementPortal::class)
                ->middleware(EnsureKnowledgeBasePortalUrlIsCanonical::class)
                ->name('category.show');
            Route::get('/categories/{category}/{subcategory}', RenderKnowledgeManagementPortal::class)
                ->middleware(EnsureKnowledgeBasePortalUrlIsCanonical::class)
                ->name('subcategory.show');
            Route::get('/categories/{category}/articles/{article}', RenderKnowledgeManagementPortal::class)
                ->middleware(EnsureKnowledgeBasePortalUrlIsCanonical::class)
                ->name('article.show');
            Route::get('/categories/{category}/{subcategory}/articles/{article}', RenderKnowledgeManagementPortal::class)
                ->middleware(EnsureKnowledgeBasePortalUrlIsCanonical::class)
                ->name('subcategory.article.show');
            Route::get('/service-request-type/select/{categoryId?}', RenderKnowledgeManagementPortal::class)
                ->name('service-request-type.index');
            Route::get('/service-request/create/{type}', RenderKnowledgeManagementPortal::class)
                ->name('service-request.create');
            Route::get('/service-request/{serviceRequest}', RenderKnowledgeManagementPortal::class)
                ->name('service-request.show');
            Route::get('/service', RenderKnowledgeManagementPortal::class)
                ->name('service');
            Route::get('/advisories', RenderKnowledgeManagementPortal::class)
                ->name('advisories');
            Route::get('/advisories/{advisory}', RenderKnowledgeManagementPortal::class)
                ->name('advisories.show');
            Route::get('/assets', RenderKnowledgeManagementPortal::class)
                ->name('assets');
            Route::get('/licenses', RenderKnowledgeManagementPortal::class)
                ->name('licenses');
            Route::get('/projects', RenderKnowledgeManagementPortal::class)
                ->name('projects');
            Route::get('/projects/{project}', RenderKnowledgeManagementPortal::class)
                ->name('projects.show');
            Route::get('/status', RenderKnowledgeManagementPortal::class)
                ->name('status');
            Route::get('/status/{serviceMonitoringTarget}', RenderKnowledgeManagementPortal::class)
                ->name('status.show');
        });
    });
