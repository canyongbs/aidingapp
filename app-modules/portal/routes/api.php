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

use AidingApp\KnowledgeBase\Http\Controllers\KnowledgeBaseArticleMediaDownloadController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ActiveAdvisoryCountController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\AdvisoryController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\AssetManagementPortalController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\EvaluateServiceRequestAiResolutionController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\GenerateServiceRequestQuestionsController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\GetKnowledgeManagementPortalTagsController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\GetPortalProjectsController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\GetServiceRequestFormController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\GetServiceRequestsController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\GetServiceRequestUploadUrl;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalArticleController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalAuthenticateController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalCategoryController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalLogoutController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalRegisterController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalRequestAuthenticationController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalResourcesController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\KnowledgeManagementPortalSearchController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\LicenseManagementPortalController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ServiceMonitorStatusController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ServiceRequestMediaDownloadController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ServiceRequestTypesController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ShowAdvisoryController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ShowPortalOrganizationImageController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ShowPortalProjectController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\ShowServiceMonitorStatusController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\StoreKnowledgeBaseArticleVoteController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\StoreServiceRequestController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\StoreServiceRequestSecretController;
use AidingApp\Portal\Http\Controllers\KnowledgeManagementPortal\StoreServiceRequestUpdateController;
use AidingApp\Portal\Http\Middleware\EnsureKnowledgeManagementPortalIsEmbeddableAndAuthorized;
use AidingApp\Portal\Http\Middleware\EnsureKnowledgeManagementPortalIsEnabled;
use AidingApp\Portal\Http\Middleware\EnsureKnowledgeManagementPortalServiceManagementIsEnabled;
use AidingApp\Portal\Http\Middleware\EnsurePortalContactWhenAuthenticationRequired;
use App\Http\Middleware\TrackContactPresence;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;

Route::prefix('api')
    ->name('api.')
    ->middleware([
        'api',
        EnsureFrontendRequestsAreStateful::class,
        EnsureKnowledgeManagementPortalIsEnabled::class,
        EnsureKnowledgeManagementPortalIsEmbeddableAndAuthorized::class,
    ])
    ->group(function (): void {
        Route::middleware(['auth:sanctum'])->group(function (): void {
            Route::get('/user', fn () => auth('contact')->user() ?? response()->json(status: Response::HTTP_UNAUTHORIZED))
                ->name('user.auth-check');
        });

        Route::prefix('portal')
            ->name('portal.')
            ->middleware(TrackContactPresence::class)
            ->group(function (): void {
                Route::get('/', [KnowledgeManagementPortalController::class, 'show'])
                    ->name('define');

                Route::get('/resources', KnowledgeManagementPortalResourcesController::class)
                    ->name('resources');

                Route::get('/organization-image', ShowPortalOrganizationImageController::class)
                    ->name('organization-image');

                Route::post('/authenticate/request', KnowledgeManagementPortalRequestAuthenticationController::class)
                    ->middleware(['signed:relative', 'throttle:authentication-code-request'])
                    ->name('request-authentication');

                // A code that was already used, replaced by a newer one or pruned no longer exists, so tell the
                // client it can't be used rather than returning a 404 it doesn't understand.
                Route::post('/authenticate/{authentication}', KnowledgeManagementPortalAuthenticateController::class)
                    ->middleware(['signed:relative', 'throttle:authentication-code-verify', EnsureFrontendRequestsAreStateful::class])
                    ->missing(fn (): JsonResponse => response()->json(['is_expired' => true]))
                    ->name('authenticate.embedded');

                Route::post('/register/{authentication}', KnowledgeManagementPortalRegisterController::class)
                    ->middleware(['signed:relative', 'throttle:authentication-code-verify', EnsureFrontendRequestsAreStateful::class])
                    ->missing(fn (): JsonResponse => response()->json(['is_expired' => true]))
                    ->name('authenticate.register.embedded');

                Route::post('/logout', KnowledgeManagementPortalLogoutController::class)
                    ->name('logout');

                Route::post('/search', [KnowledgeManagementPortalSearchController::class, 'get'])
                    ->name('search');

                Route::get('/categories', [KnowledgeManagementPortalCategoryController::class, 'index'])
                    ->name('category.index');

                Route::get('/categories/{category}', [KnowledgeManagementPortalCategoryController::class, 'show'])
                    ->name('category.show');

                Route::get('/categories/{category}/articles/{article}', [KnowledgeManagementPortalArticleController::class, 'showLegacy'])
                    ->name('article.show');

                Route::get('/articles/{article}', [KnowledgeManagementPortalArticleController::class, 'show'])
                    ->name('article.show-canonical');

                Route::get('/tags', GetKnowledgeManagementPortalTagsController::class)
                    ->name('tags.index');

                Route::middleware(EnsureKnowledgeManagementPortalServiceManagementIsEnabled::class)->group(function (): void {
                    Route::get('/service-request-type/select', [ServiceRequestTypesController::class, 'index'])
                        ->name('service-request-type.index');

                    Route::get('/service-requests', [GetServiceRequestsController::class, 'index'])
                        ->name('service-request.index');

                    Route::get('/service-request/create/{type}', GetServiceRequestFormController::class)
                        ->name('service-request.create');

                    Route::post('/service-request/create/{type}', StoreServiceRequestController::class)
                        ->middleware(['auth:sanctum'])
                        ->name('service-request.store');

                    Route::post('/service-request/create/{type}/generate-questions', GenerateServiceRequestQuestionsController::class)
                        ->middleware(['auth:sanctum'])
                        ->name('service-request.generate-questions');

                    Route::post('/service-request/create/{type}/evaluate-ai-resolution', EvaluateServiceRequestAiResolutionController::class)
                        ->middleware(['auth:sanctum'])
                        ->name('service-request.evaluate-ai-resolution');

                    Route::get('/service-request/request-upload-url', GetServiceRequestUploadUrl::class)
                        ->middleware(['auth:sanctum'])
                        ->name('service-request.request-upload-url');

                    Route::post('/service-request/store-secret', StoreServiceRequestSecretController::class)
                        ->middleware(['auth:sanctum', 'throttle:service-request-secrets'])
                        ->name('service-request.store-secret');

                    Route::get('/service-request/{serviceRequest}', [GetServiceRequestsController::class, 'show'])
                        ->middleware(['auth:sanctum'])
                        ->name('service-request.show');
                    Route::post('/service-request-update/store', StoreServiceRequestUpdateController::class)
                        ->name('service-request-update.storeServiceRequestUpdate');
                    Route::get('/service-request/media/{media}/download', ServiceRequestMediaDownloadController::class)
                        ->name('service-request.media.download');
                });

                Route::get('/knowledge-base-article/media/{media}/download', KnowledgeBaseArticleMediaDownloadController::class)
                    ->name('knowledge-base-article.media.download');
                Route::post('/knowledge_base_article_vote/store', StoreKnowledgeBaseArticleVoteController::class)
                    ->name('knowledge_base_article_vote.storeKnowledgeBaseArticleVote');

                Route::get('/product-licenses', LicenseManagementPortalController::class)
                    ->middleware(['auth:sanctum'])
                    ->name('product.licenses');

                Route::get('/advisories', AdvisoryController::class)
                    ->middleware([EnsurePortalContactWhenAuthenticationRequired::class])
                    ->name('advisories');
                Route::get('/advisories/active-count', ActiveAdvisoryCountController::class)
                    ->middleware([EnsurePortalContactWhenAuthenticationRequired::class])
                    ->name('advisories.active-count');
                Route::get('/advisories/{advisory}', ShowAdvisoryController::class)
                    ->middleware([EnsurePortalContactWhenAuthenticationRequired::class])
                    ->whereUuid('advisory')
                    ->name('advisories.show');
                Route::get('/status', ServiceMonitorStatusController::class)
                    ->middleware(['auth:sanctum'])
                    ->name('status');
                Route::get('/status/{serviceMonitoringTarget}', ShowServiceMonitorStatusController::class)
                    ->middleware(['auth:sanctum'])
                    ->whereUuid('serviceMonitoringTarget')
                    ->name('status.show');
                Route::get('/assets', AssetManagementPortalController::class)
                    ->middleware(['auth:sanctum'])
                    ->name('assets.index');

                Route::get('/projects', GetPortalProjectsController::class)
                    ->middleware(['auth:sanctum'])
                    ->name('projects.index');

                Route::get('/projects/{portalProject}', ShowPortalProjectController::class)
                    ->middleware(['auth:sanctum'])
                    ->name('projects.show');
            });
    });
