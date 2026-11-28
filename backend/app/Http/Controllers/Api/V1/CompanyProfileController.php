<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateCompanyProfileRequest;
use App\Http\Resources\CompanyResource;
use App\Services\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CompanyProfileController extends Controller
{
    public function __construct(private CompanyService $companyService)
    {
    }

    /**
     * API-COM-01: GET /api/v1/company/profile
     */
    public function show(Request $request): JsonResponse
    {
        $company = $this->companyService->show($request->user());
        Gate::authorize('view', $company);

        return response()->json([
            'data' => (new CompanyResource($company))->toArray($request),
        ]);
    }

    /**
     * API-COM-02: PATCH /api/v1/company/profile
     */
    public function update(UpdateCompanyProfileRequest $request): JsonResponse
    {
        $company = $this->companyService->show($request->user());
        Gate::authorize('update', $company);

        $updatedCompany = $this->companyService->update(
            $request->user(),
            $request->validated()
        );

        return response()->json([
            'data' => (new CompanyResource($updatedCompany))->toArray($request),
        ]);
    }

    public function uploadDocument(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file'          => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'document_type' => ['required', 'string', 'in:business_license,tax_certificate,authorization_letter,other'],
        ]);

        $doc = $this->companyService->uploadVerificationDocument(
            $request->user(),
            $request->file('file'),
            $validated['document_type']
        );

        return response()->json([
            'data' => [
                'id'                => $doc->id,
                'document_type'     => $doc->document_type,
                'original_filename' => $doc->original_filename,
                'mime_type'         => $doc->mime_type,
                'file_size'         => (int) $doc->file_size,
                'created_at'        => $doc->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function deleteDocument(Request $request, int $docId): JsonResponse
    {
        $this->companyService->deleteVerificationDocument($request->user(), $docId);

        return response()->json([
            'data' => ['deleted' => true],
        ]);
    }

    public function streamDocument(Request $request, int $docId)
    {
        return $this->companyService->streamOwnDocument($request->user(), $docId);
    }

    public function submitVerification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name'         => ['nullable', 'string', 'max:200'],
            'tax_code'             => ['nullable', 'string', 'max:50'],
            'legal_representative' => ['nullable', 'string', 'max:150'],
            'address'              => ['nullable', 'string', 'max:255'],
            'website_url'          => ['nullable', 'url', 'max:255'],
            'description'          => ['nullable', 'string', 'max:10000'],
            'note'                 => ['nullable', 'string', 'max:1000'],
        ]);

        $company = $this->companyService->submitVerification($request->user(), $validated);

        return response()->json([
            'data' => (new CompanyResource($company))->toArray($request),
        ]);
    }
}
