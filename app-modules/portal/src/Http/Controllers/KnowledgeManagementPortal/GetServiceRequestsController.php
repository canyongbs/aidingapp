<?php

/*
<COPYRIGHT>

    Copyright © 2016-2027, Canyon GBS Inc. All rights reserved.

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

use AidingApp\Contact\Models\Contact;
use AidingApp\Portal\DataTransferObjects\ServiceRequestData;
use AidingApp\Portal\Enums\ServiceRequestTab;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Models\Scopes\WithPublicLastUpdatedAt;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestUpdate;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class GetServiceRequestsController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $contact = auth('contact')->user();

        if (! $contact) {
            return response()->json();
        }

        $validated = $request->validate([
            'tab' => ['nullable', Rule::enum(ServiceRequestTab::class)],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $tab = ServiceRequestTab::tryFrom($validated['tab'] ?? '') ?? ServiceRequestTab::All;
        $search = $validated['search'] ?? null;

        $serviceRequests = ServiceRequest::query()
            ->whereBelongsTo($contact, 'respondent')
            ->with([
                'serviceRequestFormSubmission',
                'status' => fn (Relation $query): Relation => $query->withTrashed(),
                'priority' => fn (Relation $query): Relation => $query->withTrashed(),
                'priority.type' => fn (Relation $query): Relation => $query->withTrashed(),
            ])
            ->tap(new WithPublicLastUpdatedAt())
            ->tap(fn (Builder $query) => $tab->apply($query))
            ->when(filled($search), function (Builder $query) use ($search): void {
                // The portal shows request numbers with a leading `#` that isn't part of the stored number.
                $number = Str::ltrim($search, '#');

                $query->where(fn (Builder $query): Builder => $query
                    ->whereRaw('lower(coalesce((select service_request_form_submissions.description from service_request_form_submissions where service_request_form_submissions.id = service_requests.service_request_form_submission_id and service_request_form_submissions.deleted_at is null), service_requests.title)) like ?', [$this->searchPattern($search)])
                    ->when(filled($number), fn (Builder $query): Builder => $query
                        ->orWhereRaw('lower(service_requests.service_request_number) like ?', [$this->searchPattern($number)])));
            })
            ->orderByRaw(WithPublicLastUpdatedAt::expression() . ' desc')
            ->orderBy('service_requests.id')
            ->paginate(10);

        $serviceRequests->through(fn (ServiceRequest $serviceRequest): ServiceRequestData => ServiceRequestData::fromModel($serviceRequest));

        return response()->json([
            'data' => $serviceRequests->items(),
            'meta' => [
                'current_page' => $serviceRequests->currentPage(),
                'last_page' => $serviceRequests->lastPage(),
                'from' => $serviceRequests->firstItem() ?? 0,
                'to' => $serviceRequests->lastItem() ?? 0,
                'total' => $serviceRequests->total(),
                'per_page' => $serviceRequests->perPage(),
            ],
            'counts' => $this->countByTab($contact),
            'needs_reply_count' => ServiceRequest::query()
                ->whereBelongsTo($contact, 'respondent')
                ->whereHas('status', fn (Builder $query): Builder => $query
                    ->withTrashed()
                    ->where('classification', SystemServiceRequestClassification::Waiting))
                ->count(),
        ]);
    }

    public function show(ServiceRequest $serviceRequest): JsonResponse
    {
        abort_unless($serviceRequest->respondent()->is(auth('contact')->user()), Response::HTTP_NOT_FOUND);

        return response()->json([
            'serviceRequestDetails' => [
                'id' => $serviceRequest->getKey(),
                'title' => $serviceRequest->title,
                'description' => $serviceRequest->close_details,
                'serviceRequestNumber' => $serviceRequest->service_request_number,
                'statusName' => $serviceRequest->status?->name,
                'statusColor' => $serviceRequest->status?->color->value,
                'typeName' => $serviceRequest->priority?->type?->name,
                'dateOpened' => $serviceRequest->created_at->toIso8601String(),
                'lastUpdated' => $serviceRequest->updated_at->toIso8601String(),
            ],
            'acceptedMimeTypes' => (new ServiceRequestUpdate())->getMediaCollection('uploads')->acceptsMimeTypes,
            'serviceRequestUpdates' => $serviceRequest
                ->serviceRequestUpdates()
                ->latest('created_at')
                ->where('internal', false)
                ->paginate(5)
                ->through(function (ServiceRequestUpdate $serviceRequestUpdate): array {
                    return [
                        'id' => $serviceRequestUpdate->getKey(),
                        'update' => $serviceRequestUpdate->update,
                        'created_by_type' => $serviceRequestUpdate->created_by_type,
                        'created_at' => $serviceRequestUpdate->created_at->toIso8601String(),
                        'media' => $serviceRequestUpdate->getUploadedMedia(),
                    ];
                })
                ->toArray(),
        ]);
    }

    /**
     * Counts every request the contact has in each tab, regardless of any search.
     *
     * @return array<string, int>
     */
    protected function countByTab(Contact $contact): array
    {
        return collect(ServiceRequestTab::cases())
            ->mapWithKeys(fn (ServiceRequestTab $tab): array => [
                $tab->value => ServiceRequest::query()
                    ->whereBelongsTo($contact, 'respondent')
                    ->tap(fn (Builder $query) => $tab->apply($query))
                    ->count(),
            ])
            ->all();
    }

    protected function searchPattern(string $search): string
    {
        return '%' . addcslashes(Str::lower($search), '%_\\') . '%';
    }
}
