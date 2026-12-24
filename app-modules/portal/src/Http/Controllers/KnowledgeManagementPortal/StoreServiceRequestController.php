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

use AidingApp\Contact\Models\Contact;
use AidingApp\Form\Actions\GenerateSubmissibleValidation;
use AidingApp\Form\Filament\Blocks\PasswordFormFieldBlock;
use AidingApp\Form\Filament\Blocks\UploadFormFieldBlock;
use AidingApp\Portal\Actions\GenerateServiceRequestForm;
use AidingApp\Portal\Actions\ProcessServiceRequestSubmissionField;
use AidingApp\Portal\Jobs\PersistServiceRequestUpload;
use AidingApp\ServiceManagement\Actions\AttachServiceRequestSecrets;
use AidingApp\ServiceManagement\Actions\CreateServiceRequestAction;
use AidingApp\ServiceManagement\Actions\ResolveUploadsMediaCollectionForServiceRequest;
use AidingApp\ServiceManagement\DataTransferObjects\ServiceRequestDataObject;
use AidingApp\ServiceManagement\Enums\ServiceRequestFileUploadType;
use AidingApp\ServiceManagement\Enums\ServiceRequestUpdateType;
use AidingApp\ServiceManagement\Enums\SystemServiceRequestClassification;
use AidingApp\ServiceManagement\Models\MediaCollections\UploadsMediaCollection;
use AidingApp\ServiceManagement\Models\Scopes\SelectableServiceRequestStatuses;
use AidingApp\ServiceManagement\Models\Secret;
use AidingApp\ServiceManagement\Models\ServiceRequest;
use AidingApp\ServiceManagement\Models\ServiceRequestForm;
use AidingApp\ServiceManagement\Models\ServiceRequestPriority;
use AidingApp\ServiceManagement\Models\ServiceRequestStatus;
use AidingApp\ServiceManagement\Models\ServiceRequestType;
use AidingApp\Timeline\Events\TimelineableRecordCreated;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class StoreServiceRequestController extends Controller
{
    public function __invoke(Request $request, ServiceRequestType $type): JsonResponse
    {
        $contact = auth('contact')->user();

        abort_if(is_null($contact), Response::HTTP_UNAUTHORIZED);

        abort_unless($type->isVisibleToContactType($contact->type_id), Response::HTTP_NOT_FOUND);

        $uploadsMediaCollection = app(ResolveUploadsMediaCollectionForServiceRequest::class)();

        $form = app(GenerateServiceRequestForm::class)->execute($type, $uploadsMediaCollection, shouldCombineFirstStepIfEnabled: true);

        try {
            $data = $this->validateRequest($request, $form, $type);
        } catch (ValidationException $exception) {
            return response()->json([
                'errors' => (object) $exception->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $defaultPriority = $type->defaultPriority()->first();
        $priority = $defaultPriority ?? $type->priorities()->findOrFail($data->pull('Main.priority'));

        assert($priority instanceof ServiceRequestPriority);

        DB::beginTransaction();

        try {
            $serviceRequest = $this->createServiceRequest($data, $priority, $contact);

            if (! $serviceRequest) {
                DB::rollBack();

                return response()->json([
                    'errors' => ['An error occurred while saving the Service Request.'],
                ], Response::HTTP_INTERNAL_SERVER_ERROR);
            }

            $updateUuids = $this->generateUpdateUuids($request);

            $this->storeClarifyingQuestions($request, $serviceRequest, $contact, $type, $updateUuids);

            $this->handleAiResolution($request, $serviceRequest, $contact, $type, $updateUuids);

            $this->dispatchFileUploads($data, $serviceRequest, $uploadsMediaCollection);

            $hasAdditionalData = $this->createFormSubmission(
                $form,
                $data,
                $serviceRequest,
                $priority,
                $contact,
                $uploadsMediaCollection,
            );

            if (! $hasAdditionalData) {
                DB::commit();

                return response()->json([
                    'message' => 'Service Request Form submitted successfully.',
                ]);
            }

            DB::commit();
        } catch (ValidationException $exception) {
            DB::rollBack();

            return response()->json([
                'errors' => (object) $exception->errors(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (Throwable $exception) {
            DB::rollBack();

            report($exception);

            return response()->json([
                'errors' => ['An error occurred while submitting the Service Request Form.'],
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return response()->json([
            'message' => 'Service Request Form submitted successfully.',
        ]);
    }

    /**
     * @return Collection<string, mixed>
     */
    protected function validateRequest(Request $request, ServiceRequestForm $form, ServiceRequestType $type): Collection
    {
        $rules = [
            ...app(GenerateSubmissibleValidation::class)($form),
            'Questions' => ['nullable', 'array'],
            'Questions.*' => ['required', 'string'],
            'Question' => ['nullable', 'array'],
            'Question.*' => ['required', 'string'],
            'is_ai_resolution_attempted' => ['nullable', 'boolean'],
            'is_ai_resolution_successful' => ['nullable', 'boolean'],
            'ai_resolution_confidence_score' => ['nullable', 'integer', 'min:1', 'max:100'],
            'encrypted_ai_proposed_answer' => ['required_if:is_ai_resolution_attempted,true', 'nullable', 'string'],
            // Security: Validate file upload paths match expected pattern (tmp/{uuid}.{extension})
            'Main.upload-file' => ['nullable', 'array'],
            'Main.upload-file.*.path' => [
                'required_with:Main.upload-file',
                'string',
                'regex:' . UploadFormFieldBlock::TEMPORARY_UPLOAD_PATH_PATTERN,
            ],
            'Main.upload-file.*.originalFileName' => ['required_with:Main.upload-file', 'string', 'max:255'],
        ];

        $rules['Main.priority'] ??= [];
        $rules['Main.priority'][] = Rule::prohibitedIf(
            fn (): bool => $type->defaultPriority()->exists(),
        );

        $validator = Validator::make($request->all(), $rules);

        $contact = auth('contact')->user();

        assert($contact instanceof Contact);

        $validator->after(function (ValidatorInstance $validator) use ($contact, $form, $request): void {
            foreach ($form->steps as $step) {
                foreach ($step->fields as $field) {
                    if ($field->type !== PasswordFormFieldBlock::type()) {
                        continue;
                    }

                    $secretId = $request->input("{$step->label}.{$field->getKey()}");

                    if (blank($secretId)) {
                        continue;
                    }

                    $isOwnedUnrelatedSecret = Secret::query()
                        ->whereKey($secretId)
                        ->whereNull('related_id')
                        ->where('author_type', $contact->getMorphClass())
                        ->where('author_id', $contact->getKey())
                        ->exists();

                    if (! $isOwnedUnrelatedSecret) {
                        $validator->errors()->add("{$step->label}.{$field->getKey()}", 'The selected password is invalid.');
                    }
                }
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return collect($validator->validated())->except(['Questions', 'Question']);
    }

    /**
     * @param Collection<string, mixed> $data
     */
    protected function createServiceRequest(
        Collection $data,
        ServiceRequestPriority $priority,
        Contact $contact
    ): ?ServiceRequest {
        $serviceRequestStatus = ServiceRequestStatus::query()
            ->where('classification', SystemServiceRequestClassification::Open)
            ->where('name', 'New')
            ->where('is_system_protected', true)
            ->firstOrFail();

        return app(CreateServiceRequestAction::class)->execute(
            ServiceRequestDataObject::fromData([
                'type_id' => $priority->type->getKey(),
                'priority_id' => $priority->getKey(),
                'status_id' => $serviceRequestStatus->getKey(),
                'respondent_id' => $contact->getKey(),
                'title' => $data->pull('Main.title'),
                'close_details' => $data->pull('Main.description'),
            ])
        );
    }

    /**
     * @return Collection<int, non-empty-string>
     */
    protected function generateUpdateUuids(Request $request): Collection
    {
        $count = 0;

        $questions = $request->input('Questions', $request->input('Question', []));
        $count += count($questions) * 2;

        if ($request->boolean('is_ai_resolution_attempted') && $request->input('encrypted_ai_proposed_answer')) {
            $count += 1; // AI proposed answer

            if ($request->boolean('is_ai_resolution_successful')) {
                $count += 1; // User confirmation
            } else {
                $count += 2; // User decline + internal note
            }
        }

        if ($count === 0) {
            return collect();
        }

        return collect(range(1, $count))
            ->map(fn (): string => (string) Str::orderedUuid())
            ->sort()
            ->values();
    }

    /**
     * @param Collection<int, non-empty-string> $updateUuids
     */
    protected function storeClarifyingQuestions(
        Request $request,
        ServiceRequest $serviceRequest,
        Contact $contact,
        ServiceRequestType $type,
        Collection $updateUuids
    ): void {
        $questions = $request->input('Questions', $request->input('Question', []));

        if (empty($questions)) {
            return;
        }

        foreach ($questions as $encryptedQuestion => $answer) {
            $payload = json_decode(decrypt($encryptedQuestion), true);

            abort_if(
                ! is_array($payload)
                    || ($payload['contact_id'] ?? null) !== $contact->getKey()
                    || ($payload['type_id'] ?? null) !== $type->getKey(),
                Response::HTTP_FORBIDDEN
            );

            $questionUpdate = $serviceRequest->serviceRequestUpdates()->createQuietly([
                'id' => $updateUuids->shift(),
                'update' => $payload['text'],
                'update_type' => ServiceRequestUpdateType::ClarifyingQuestion,
                'internal' => false,
                'created_by_id' => $serviceRequest->getKey(),
                'created_by_type' => $serviceRequest->getMorphClass(),
            ]);

            TimelineableRecordCreated::dispatch($serviceRequest, $questionUpdate);

            $answerUpdate = $serviceRequest->serviceRequestUpdates()->createQuietly([
                'id' => $updateUuids->shift(),
                'update' => $answer,
                'update_type' => ServiceRequestUpdateType::ClarifyingAnswer,
                'internal' => false,
                'created_by_id' => $contact->getKey(),
                'created_by_type' => $contact->getMorphClass(),
            ]);

            TimelineableRecordCreated::dispatch($serviceRequest, $answerUpdate);
        }
    }

    /**
     * @param Collection<int, non-empty-string> $updateUuids
     */
    protected function handleAiResolution(
        Request $request,
        ServiceRequest $serviceRequest,
        Contact $contact,
        ServiceRequestType $type,
        Collection $updateUuids
    ): void {
        if (! $request->boolean('is_ai_resolution_attempted')) {
            return;
        }

        $serviceRequest->is_ai_resolution_attempted = true;
        $serviceRequest->ai_resolution_confidence_score = $request->integer('ai_resolution_confidence_score');
        $serviceRequest->is_ai_resolution_successful = false;

        $encryptedAnswer = $request->input('encrypted_ai_proposed_answer');

        if (! $encryptedAnswer) {
            $serviceRequest->save();

            return;
        }

        $payload = json_decode(decrypt($encryptedAnswer), true);

        abort_if(
            ! is_array($payload)
                || ($payload['contact_id'] ?? null) !== $contact->getKey()
                || ($payload['type_id'] ?? null) !== $type->getKey(),
            Response::HTTP_FORBIDDEN
        );

        $aiProposedAnswer = $payload['text'];
        $confidenceScore = $request->integer('ai_resolution_confidence_score');

        $this->createAiProposedAnswerUpdate($serviceRequest, $aiProposedAnswer, $updateUuids);

        if ($request->boolean('is_ai_resolution_successful')) {
            $this->handleAiResolutionAccepted($serviceRequest, $contact, $updateUuids);
        } else {
            $this->handleAiResolutionDeclined($serviceRequest, $contact, $aiProposedAnswer, $confidenceScore, $updateUuids);
        }

        $serviceRequest->save();
    }

    /**
     * @param Collection<int, non-empty-string> $updateUuids
     */
    protected function createAiProposedAnswerUpdate(
        ServiceRequest $serviceRequest,
        string $aiProposedAnswer,
        Collection $updateUuids
    ): void {
        $aiAnswerUpdate = $serviceRequest->serviceRequestUpdates()->createQuietly([
            'id' => $updateUuids->shift(),
            'update' => "Based on the information you've provided, here is a potential solution:\n\n{$aiProposedAnswer}\n\nDid this resolve your issue?",
            'update_type' => ServiceRequestUpdateType::AiResolutionProposed,
            'internal' => false,
            'created_by_id' => $serviceRequest->getKey(),
            'created_by_type' => $serviceRequest->getMorphClass(),
        ]);

        TimelineableRecordCreated::dispatch($serviceRequest, $aiAnswerUpdate);
    }

    /**
     * @param Collection<int, non-empty-string> $updateUuids
     */
    protected function handleAiResolutionAccepted(
        ServiceRequest $serviceRequest,
        Contact $contact,
        Collection $updateUuids
    ): void {
        $serviceRequest->is_ai_resolution_successful = true;

        $userConfirmationUpdate = $serviceRequest->serviceRequestUpdates()->createQuietly([
            'id' => $updateUuids->shift(),
            'update' => 'Yes, this resolved my issue.',
            'update_type' => ServiceRequestUpdateType::AiResolutionResponse,
            'internal' => false,
            'created_by_id' => $contact->getKey(),
            'created_by_type' => $contact->getMorphClass(),
        ]);

        TimelineableRecordCreated::dispatch($serviceRequest, $userConfirmationUpdate);

        $closedStatus = ServiceRequestStatus::query()
            ->tap(new SelectableServiceRequestStatuses())
            ->where('classification', SystemServiceRequestClassification::Closed)
            ->first();

        if ($closedStatus) {
            $serviceRequest->status_id = $closedStatus->getKey();
            $serviceRequest->status_updated_at = CarbonImmutable::now();
        }
    }

    /**
     * @param Collection<int, non-empty-string> $updateUuids
     */
    protected function handleAiResolutionDeclined(
        ServiceRequest $serviceRequest,
        Contact $contact,
        string $aiProposedAnswer,
        int $confidenceScore,
        Collection $updateUuids
    ): void {
        $serviceRequest->is_ai_resolution_successful = false;

        $userDeclineUpdate = $serviceRequest->serviceRequestUpdates()->createQuietly([
            'id' => $updateUuids->shift(),
            'update' => 'No, this did not resolve my issue.',
            'update_type' => ServiceRequestUpdateType::AiResolutionResponse,
            'internal' => false,
            'created_by_id' => $contact->getKey(),
            'created_by_type' => $contact->getMorphClass(),
        ]);

        TimelineableRecordCreated::dispatch($serviceRequest, $userDeclineUpdate);

        $serviceRequest->serviceRequestUpdates()->createQuietly([
            'id' => $updateUuids->shift(),
            'update' => "AI Resolution Attempt (Confidence: {$confidenceScore}%)\n\nProposed Answer:\n{$aiProposedAnswer}\n\nUser indicated this did not resolve their issue.",
            'update_type' => ServiceRequestUpdateType::AiResolutionSummary,
            'internal' => true,
            'created_by_id' => $serviceRequest->getKey(),
            'created_by_type' => $serviceRequest->getMorphClass(),
        ]);
    }

    /**
     * @param Collection<string, mixed> $data
     */
    protected function dispatchFileUploads(
        Collection $data,
        ServiceRequest $serviceRequest,
        UploadsMediaCollection $uploadsMediaCollection
    ): void {
        /** @var array<int, array{path: string, originalFileName: string}> $filesData */
        $filesData = $data->pull('Main.upload-file', []);
        $files = collect($filesData);

        Bus::batch([
            ...$files->map(function (array $file) use ($uploadsMediaCollection, $serviceRequest): PersistServiceRequestUpload {
                return new PersistServiceRequestUpload(
                    $serviceRequest,
                    $file['path'],
                    $file['originalFileName'],
                    $uploadsMediaCollection->getName(),
                );
            }),
        ])
            ->name("persist-service-request-uploads-{$serviceRequest->getKey()}")
            ->dispatchAfterResponse();
    }

    /**
     * @param Collection<string, mixed> $data
     */
    protected function createFormSubmission(
        ServiceRequestForm $form,
        Collection $data,
        ServiceRequest $serviceRequest,
        ServiceRequestPriority $priority,
        Contact $contact,
        UploadsMediaCollection $uploadsMediaCollection,
    ): bool {
        if (empty($priority->type->form)) {
            return false;
        }

        $submission = $form->submissions()
            ->make([
                'submitted_at' => now(),
            ]);

        $submission->priority()->associate($priority);

        $data->pull('recaptcha-token');

        if ($data->filter()->isEmpty()) {
            return false;
        }

        $submission->save();

        $secretIds = [];

        foreach ($form->steps as $step) {
            $fields = $step->fields
                ->pluck('type', 'id')
                ->all();

            foreach ($data[$step->label] ?? [] as $fieldId => $response) {
                if (($fields[$fieldId] ?? null) === UploadFormFieldBlock::type() && is_array($response)) {
                    $response = $this->persistUploadFieldFiles(
                        $serviceRequest,
                        $response,
                        $uploadsMediaCollection->getName(),
                    );
                }

                app(ProcessServiceRequestSubmissionField::class)->execute(
                    $submission,
                    $fieldId,
                    $response,
                    $fields,
                );

                if (($fields[$fieldId] ?? null) === PasswordFormFieldBlock::type() && filled($response)) {
                    $secretIds[] = $response;
                }
            }
        }

        $submission->save();

        $serviceRequest->serviceRequestFormSubmission()->associate($submission);

        if ($submission->author) {
            $serviceRequest->respondent()->associate($submission->author);
        }

        $serviceRequest->save();

        app(AttachServiceRequestSecrets::class)($serviceRequest, $secretIds, $contact);

        return true;
    }

    /**
     * @param array<int, array<string, string>> $files
     *
     * @return array<int, string>
     */
    protected function persistUploadFieldFiles(
        ServiceRequest $serviceRequest,
        array $files,
        string $collection,
    ): array {
        $mediaIds = [];

        foreach ($files as $file) {
            $path = $file['path'] ?? null;
            $originalFileName = $file['originalFileName'] ?? $file['original_file_name'] ?? 'file';

            if (! $path) {
                continue;
            }

            $this->ensureIsTemporaryUploadPath($path);

            if (! Storage::disk('s3')->exists($path)) {
                continue;
            }

            try {
                $media = $serviceRequest
                    ->addMediaFromDisk($path, 's3')
                    ->usingName(pathinfo($originalFileName, PATHINFO_FILENAME))
                    ->createdBy($serviceRequest->respondent)
                    ->withCustomProperties([
                        ServiceRequestFileUploadType::CUSTOM_PROPERTY => ServiceRequestFileUploadType::RequestSubmission->value,
                    ])
                    ->toMediaCollection($collection);
            } finally {
                Storage::disk('s3')->delete($path);
            }

            $mediaIds[] = $media->getKey();
        }

        return $mediaIds;
    }

    protected function ensureIsTemporaryUploadPath(string $path): void
    {
        if (! preg_match(UploadFormFieldBlock::TEMPORARY_UPLOAD_PATH_PATTERN, $path)) {
            throw new InvalidArgumentException('The upload path must be a temporary upload.');
        }
    }
}
