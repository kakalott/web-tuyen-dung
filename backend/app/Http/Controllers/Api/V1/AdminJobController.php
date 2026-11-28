<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewJobRequest;
use App\Http\Resources\JobResource;
use App\Models\Job;
use App\Services\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminJobController extends Controller
{
    public function __construct(private AdminService $adminService)
    {
    }

    /**
     * GET /api/v1/admin/jobs (Danh sách tin tuyển dụng cho Admin lọc theo tab & search)
     */
    public function index(Request $request): JsonResponse
    {
        $result = $this->adminService->listJobs([
            'status'    => $request->query('status', $request->query('tab', 'pending')),
            'search'    => $request->query('search', ''),
            'page'      => (int) $request->query('page', 1),
            'page_size' => (int) $request->query('page_size', 15),
        ]);

        $paginator = $result['paginator'];

        return response()->json([
            'data' => [
                'items'      => JobResource::collection($paginator->items())->resolve($request),
                'summary'    => $result['summary'],
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'page_size'    => $paginator->perPage(),
                    'total'        => $paginator->total(),
                    'last_page'    => $paginator->lastPage(),
                ],
            ],
        ]);
    }

    /**
     * API-ADM-04: GET /api/v1/admin/jobs/pending
     */
    public function pendingJobs(Request $request): JsonResponse
    {
        $paginator = $this->adminService->listPendingJobs($request->only(['page', 'page_size']));

        return response()->json([
            'data' => [
                'items' => JobResource::collection($paginator->items())->resolve($request),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'page_size'    => $paginator->perPage(),
                    'total'        => $paginator->total(),
                    'last_page'    => $paginator->lastPage(),
                ],
            ],
        ]);
    }

    /**
     * API-ADM-05: GET /api/v1/admin/jobs/{id}
     */
    public function showJob(Request $request, int $id): JsonResponse
    {
        $job = $this->adminService->showJob($id);

        return response()->json([
            'data' => (new JobResource($job))->resolve($request),
        ]);
    }

    /**
     * API-ADM-06: PATCH /api/v1/admin/jobs/{id}/review
     */
    public function reviewJob(ReviewJobRequest $request, int $id): JsonResponse
    {
        $job = Job::findOrFail($id);
        Gate::authorize('review', $job);

        $reviewedJob = $this->adminService->reviewJob(
            $request->user(),
            $id,
            $request->validated('decision'),
            $request->validated('reason')
        );

        return response()->json([
            'data' => (new JobResource($reviewedJob))->resolve($request),
        ]);
    }

    /**
     * API-ADM-07: PATCH /api/v1/admin/jobs/{id}/hide
     */
    public function hideJob(ReviewJobRequest $request, int $id): JsonResponse
    {
        $job = Job::findOrFail($id);
        Gate::authorize('hide', $job);

        $hiddenJob = $this->adminService->hideJob(
            $request->user(),
            $id,
            $request->validated('reason')
        );

        return response()->json([
            'data' => (new JobResource($hiddenJob))->resolve($request),
        ]);
    }

    /**
     * PATCH /api/v1/admin/jobs/{id}/unhide
     */
    public function unhide(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $job = Job::findOrFail($id);
        Gate::authorize('unhide', $job);

        $unhiddenJob = $this->adminService->unhideJob(
            $request->user(),
            $id,
            $validated['note'] ?? null
        );

        return response()->json([
            'data' => (new JobResource($unhiddenJob))->resolve($request),
        ]);
    }
}
