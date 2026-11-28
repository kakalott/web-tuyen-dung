<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Company;
use App\Models\CompanyVerificationDocument;
use App\Models\CompanyVerificationHistory;
use App\Models\Job;
use App\Models\JobSkill;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdminService
{
    public const REVOKED_HIDDEN_PREFIX = 'Doanh nghiệp bị thu hồi xác minh:';

    public function __construct(private ?ExpirationSyncService $expirationSync = null)
    {
    }

    private function syncExpirations(): ExpirationSyncService
    {
        return $this->expirationSync ??= app(ExpirationSyncService::class);
    }
    /**
     * Danh sách doanh nghiệp tổng hợp theo tab (unverified | verified | all) kèm Risk Metrics.
     */
    public function listCompanies(array $filters = []): array
    {
        $status = (string) ($filters['verification_status'] ?? 'unverified');
        $requestStatus = trim((string) ($filters['verification_request_status'] ?? ''));
        $search = trim((string) ($filters['search'] ?? ''));
        $sort = (string) ($filters['sort'] ?? 'oldest');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $safePageSize = max(1, min(100, (int) ($filters['page_size'] ?? 15)));

        $query = Company::with(['user:id,name,email,account_status', 'verifier:id,name,email'])
            ->withCount([
                'verificationDocuments as documents_count',
                'jobs as jobs_total',
                'jobs as active_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'approved')
                    ->where('publication_status', 'active'),
                'jobs as hidden_jobs_count' => fn ($q) => $q
                    ->where('publication_status', 'hidden'),
                'jobs as rejected_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'rejected'),
                'jobs as pending_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'pending'),
                'jobs as revoked_hidden_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'approved')
                    ->where('publication_status', 'hidden')
                    ->where('hidden_reason', 'like', self::REVOKED_HIDDEN_PREFIX . '%')
                    ->where(function ($sub) {
                        $sub->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    }),
            ]);

        if (in_array($status, ['unverified', 'verified'], true)) {
            $query->where('verification_status', $status);
        }

        if (in_array($requestStatus, ['not_submitted', 'pending', 'approved', 'needs_supplement', 'rejected'], true)) {
            $query->where('verification_request_status', $requestStatus);
        }

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(function ($q) use ($escaped) {
                $q->where('company_name', 'like', "%{$escaped}%")
                    ->orWhereHas('user', function ($uq) use ($escaped) {
                        $uq->where('email', 'like', "%{$escaped}%")
                            ->orWhere('name', 'like', "%{$escaped}%");
                    });
            });
        }

        if ($sort === 'violations_desc') {
            $query->orderByDesc('hidden_jobs_count')->orderByDesc('id');
        } elseif ($sort === 'newest') {
            $query->orderByDesc('created_at')->orderByDesc('id');
        } else {
            $query->orderBy('created_at', 'asc')->orderBy('id', 'asc');
        }

        $paginator = $query->paginate($safePageSize, ['*'], 'page', $page);

        return [
            'paginator' => $paginator,
            'summary'   => [
                'unverified_total' => Company::where('verification_status', 'unverified')->count(),
                'verified_total'   => Company::where('verification_status', 'verified')->count(),
            ],
        ];
    }

    /**
     * ADM-001 (API-ADM-01): Lấy danh sách doanh nghiệp chờ xác minh (unverified), có phân trang.
     */
    public function listUnverifiedCompanies(int $page = 1, int $pageSize = 15): LengthAwarePaginator
    {
        $safePageSize = max(1, min(100, $pageSize));

        return Company::with(['user:id,name,email'])
            ->where('verification_status', 'unverified')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->paginate($safePageSize, ['*'], 'page', max(1, $page));
    }

    /**
     * ADM-001 (API-ADM-02): Xem chi tiết hồ sơ doanh nghiệp phục vụ kiểm tra xác minh.
     */
    public function showCompany(int $companyId): Company
    {
        $company = Company::with([
            'user:id,name,email,account_status',
            'verifier:id,name,email',
            'verificationDocuments' => fn ($q) => $q->orderByDesc('id'),
            'verificationHistories' => fn ($q) => $q->with('actor:id,name')->orderByDesc('created_at')->orderByDesc('id'),
        ])
            ->withCount([
                'verificationDocuments as documents_count',
                'jobs as jobs_total',
                'jobs as active_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'approved')
                    ->where('publication_status', 'active'),
                'jobs as hidden_jobs_count' => fn ($q) => $q
                    ->where('publication_status', 'hidden'),
                'jobs as rejected_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'rejected'),
                'jobs as pending_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'pending'),
                'jobs as revoked_hidden_jobs_count' => fn ($q) => $q
                    ->where('review_status', 'approved')
                    ->where('publication_status', 'hidden')
                    ->where('hidden_reason', 'like', self::REVOKED_HIDDEN_PREFIX . '%')
                    ->where(function ($sub) {
                        $sub->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    }),
            ])
            ->find($companyId);

        if (!$company) {
            throw new ModelNotFoundException('Không tìm thấy doanh nghiệp.');
        }

        $recentJobs = Job::query()
            ->where('company_id', $company->id)
            ->orderByRaw("CASE WHEN publication_status = 'hidden' THEN 0 WHEN publication_status = 'active' THEN 1 ELSE 2 END ASC")
            ->orderByDesc('id')
            ->limit(10)
            ->get([
                'id',
                'title',
                'review_status',
                'publication_status',
                'hidden_reason',
                'rejection_reason',
                'created_at',
            ])
            ->map(fn (Job $job) => [
                'id'                 => $job->id,
                'title'              => $job->title,
                'review_status'      => $job->review_status,
                'publication_status' => $job->publication_status,
                'hidden_reason'      => $job->hidden_reason,
                'rejection_reason'   => $job->rejection_reason,
                'created_at'         => $job->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $company->setAttribute('recent_jobs', $recentJobs);

        return $company;
    }

    public function streamCompanyDocument(int $companyId, int $docId): StreamedResponse
    {
        $doc = CompanyVerificationDocument::where('id', $docId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        if (!Storage::disk('private_company_docs')->exists($doc->storage_key)) {
            throw new ModelNotFoundException('Không tìm thấy tệp tài liệu pháp lý.');
        }

        return Storage::disk('private_company_docs')->response($doc->storage_key, $doc->original_filename, [
            'Content-Type'  => $doc->mime_type,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * ADM-001 (API-ADM-03): Xác minh hoặc từ chối / yêu cầu bổ sung / thu hồi xác minh doanh nghiệp.
     * Dùng DB::transaction + SELECT ... FOR UPDATE để khóa bản ghi chống xung đột đồng thời.
     */
    public function verifyCompany(User $admin, int $companyId, array $dto): Company
    {
        if ($admin->role !== 'admin') {
            throw new AccessDeniedHttpException('Chỉ quản trị viên mới có quyền xác minh doanh nghiệp.');
        }

        return DB::transaction(function () use ($admin, $companyId, $dto) {
            $company = Company::where('id', $companyId)
                ->lockForUpdate()
                ->first();

            if (!$company) {
                throw new ModelNotFoundException('Không tìm thấy doanh nghiệp.');
            }

            $previousStatus = $company->verification_status;
            $previousReqStatus = $company->verification_request_status ?: 'not_submitted';

            $action = $dto['action'] ?? null;
            if (!$action) {
                $action = (($dto['verification_status'] ?? 'unverified') === 'verified') ? 'approve' : 'reject';
            }

            $status = ($action === 'approve') ? 'verified' : 'unverified';
            $newReqStatus = match ($action) {
                'approve'            => 'approved',
                'request_supplement' => 'needs_supplement',
                default              => 'rejected',
            };

            $note = isset($dto['note']) && trim((string) $dto['note']) !== ''
                ? trim((string) $dto['note'])
                : null;

            $company->verification_status = $status;
            $company->verification_request_status = $newReqStatus;
            $company->verification_note = $note;
            $company->verified_by = $admin->id;
            $company->verified_at = ($status === 'verified') ? now() : null;
            $company->save();

            $hiddenCount = 0;
            $shouldHideActive = (bool) ($dto['hide_active_jobs'] ?? true);

            if ($previousStatus === 'verified' && $status === 'unverified' && $shouldHideActive) {
                $activeJobs = Job::where('company_id', $company->id)
                    ->where('publication_status', 'active')
                    ->lockForUpdate()
                    ->get();

                $reasonText = self::REVOKED_HIDDEN_PREFIX . ' ' . trim((string) ($note ?? 'Vi phạm chính sách'));
                foreach ($activeJobs as $activeJob) {
                    $activeJob->publication_status            = 'hidden';
                    $activeJob->hidden_reason                 = $reasonText;
                    $activeJob->pending_revision_payload      = null;
                    $activeJob->pending_revision_submitted_at = null;
                    $activeJob->save();
                    $hiddenCount++;
                }
            }

            $restoredJobsCount = 0;
            $shouldRestoreHidden = (bool) ($dto['restore_hidden_jobs'] ?? true);

            if ($previousStatus === 'unverified' && $status === 'verified' && $shouldRestoreHidden) {
                $jobsToRestore = Job::query()
                    ->where('company_id', $company->id)
                    ->where('review_status', 'approved')
                    ->where('publication_status', 'hidden')
                    ->where('hidden_reason', 'like', self::REVOKED_HIDDEN_PREFIX . '%')
                    ->where(function ($query) {
                        $query->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->lockForUpdate()
                    ->get();

                foreach ($jobsToRestore as $job) {
                    $job->publication_status = 'active';
                    $job->hidden_reason      = null;
                    $job->save();
                    $restoredJobsCount++;
                }
            }

            $historyAction = ($previousStatus === 'verified' && $status === 'unverified')
                ? 'revoked'
                : match ($action) {
                    'approve'            => 'approved',
                    'request_supplement' => 'needs_supplement',
                    default              => 'rejected',
                };

            $historyNote = $note;
            if ($restoredJobsCount > 0) {
                $restoreSuffix = "Tự động khôi phục {$restoredJobsCount} tin tuyển dụng còn hiệu lực.";
                $historyNote = $historyNote ? "{$historyNote} ({$restoreSuffix})" : $restoreSuffix;
            }

            CompanyVerificationHistory::create([
                'company_id'  => $company->id,
                'actor_id'    => $admin->id,
                'action'      => $historyAction,
                'from_status' => $previousReqStatus,
                'to_status'   => $newReqStatus,
                'note'        => $historyNote,
                'created_at'  => now(),
            ]);

            $affectedApplicationsCount = 0;

            if ($status === 'verified') {
                $verifiedContent = $restoredJobsCount > 0
                    ? "Hồ sơ doanh nghiệp {$company->company_name} đã được xác minh lại. Hệ thống đã tự động hiển thị lại {$restoredJobsCount} tin tuyển dụng còn hiệu lực trước đó."
                    : "Hồ sơ doanh nghiệp \"{$company->company_name}\" đã được quản trị viên xác minh thành công.";

                Notification::create([
                    'user_id'      => $company->user_id,
                    'event_type'   => 'company.verified',
                    'content'      => $verifiedContent,
                    'related_type' => 'company',
                    'related_id'   => $company->id,
                    'created_at'   => now(),
                ]);
            } elseif ($previousStatus === 'verified' && $status === 'unverified') {
                $extraMsg = $hiddenCount > 0
                    ? " {$hiddenCount} tin tuyển dụng đang hoạt động đã được tạm ẩn."
                    : '';
                Notification::create([
                    'user_id'      => $company->user_id,
                    'event_type'   => 'company.verification_revoked',
                    'content'      => "Tài khoản doanh nghiệp {$company->company_name} đã bị thu hồi quyền xác minh. Lý do: {$note}.{$extraMsg} Vui lòng cập nhật lại hồ sơ để chờ xét duyệt lại.",
                    'related_type' => 'company',
                    'related_id'   => $company->id,
                    'created_at'   => now(),
                ]);

                // Gửi thông báo trung lập cho ứng viên có đơn đang xử lý (pending | reviewing | interview)
                $activeApplications = Application::query()
                    ->with(['job:id,title', 'candidateProfile:id,user_id'])
                    ->whereHas('job', fn ($q) => $q->where('company_id', $company->id))
                    ->whereIn('status', ['pending', 'reviewing', 'interview'])
                    ->get();

                foreach ($activeApplications as $app) {
                    if ($app->candidateProfile && $app->candidateProfile->user_id && $app->job) {
                        Notification::create([
                            'user_id'      => $app->candidateProfile->user_id,
                            'event_type'   => 'application.company_revoked',
                            'content'      => "Lưu ý về đơn ứng tuyển vị trí \"{$app->job->title}\" tại {$company->company_name}: Doanh nghiệp hiện đang tạm ngừng xác minh nên tiến trình xử lý hồ sơ có thể bị tạm hoãn. Hồ sơ của bạn vẫn được lưu giữ và bạn có thể chủ động rút hồ sơ nếu muốn.",
                            'related_type' => 'application',
                            'related_id'   => $app->id,
                            'created_at'   => now(),
                        ]);
                        $affectedApplicationsCount++;
                    }
                }
            } elseif ($action === 'request_supplement') {
                Notification::create([
                    'user_id'      => $company->user_id,
                    'event_type'   => 'company.verification_supplement_required',
                    'content'      => "Hồ sơ xác minh doanh nghiệp \"{$company->company_name}\" cần bổ sung thông tin. Lý do: {$note}",
                    'related_type' => 'company',
                    'related_id'   => $company->id,
                    'created_at'   => now(),
                ]);
            } else {
                Notification::create([
                    'user_id'      => $company->user_id,
                    'event_type'   => 'company.verification_rejected',
                    'content'      => "Yêu cầu xác minh doanh nghiệp \"{$company->company_name}\" bị từ chối. Lý do: {$note}",
                    'related_type' => 'company',
                    'related_id'   => $company->id,
                    'created_at'   => now(),
                ]);
            }

            $freshCompany = $company->fresh([
                'user:id,name,email',
                'verifier:id,name,email',
                'verificationDocuments' => fn ($q) => $q->orderByDesc('id'),
                'verificationHistories' => fn ($q) => $q->with('actor:id,name')->orderByDesc('created_at')->orderByDesc('id'),
            ]);
            $freshCompany->setAttribute('hidden_jobs_affected', $hiddenCount);
            $freshCompany->setAttribute('restored_jobs_count', $restoredJobsCount);
            $freshCompany->setAttribute('affected_applications_count', $affectedApplicationsCount);

            return $freshCompany;
        });
    }

    /**
     * Danh sách tin tuyển dụng cho Admin theo tab (pending | hidden | active | rejected | all).
     */
    public function listJobs(array $filters = []): array
    {
        $this->syncExpirations()->syncExpiredJobs();

        $status = (string) ($filters['status'] ?? 'pending');
        $search = trim((string) ($filters['search'] ?? ''));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $safePageSize = max(1, min(100, (int) ($filters['page_size'] ?? 15)));

        $query = Job::query()
            ->with([
                'company:id,company_name,verification_status',
                'jobGroup:id,name',
                'employmentType:id,name',
                'workMode:id,name',
                'seniorityLevel:id,name',
            ]);

        if ($status === 'pending') {
            $query->where(function ($q) {
                $q->where('review_status', 'pending')
                    ->orWhereNotNull('pending_revision_payload');
            });
        } elseif ($status === 'hidden') {
            $query->where('publication_status', 'hidden');
        } elseif ($status === 'active') {
            $query->where('review_status', 'approved')
                ->where('publication_status', 'active');
        } elseif ($status === 'rejected') {
            $query->where('review_status', 'rejected');
        } elseif ($status === 'expired') {
            $query->where('publication_status', 'expired');
        }

        if ($search !== '') {
            $escaped = addcslashes($search, '%_\\');
            $query->where(function ($q) use ($escaped) {
                $q->where('title', 'like', "%{$escaped}%")
                    ->orWhereHas('company', fn ($cq) => $cq->where('company_name', 'like', "%{$escaped}%"));
            });
        }

        $paginator = $query->orderByDesc('id')->paginate($safePageSize, ['*'], 'page', $page);

        return [
            'paginator' => $paginator,
            'summary'   => [
                'pending_total' => Job::where(function ($q) {
                    $q->where('review_status', 'pending')->orWhereNotNull('pending_revision_payload');
                })->count(),
                'hidden_total'   => Job::where('publication_status', 'hidden')->count(),
                'active_total'   => Job::where('review_status', 'approved')->where('publication_status', 'active')->count(),
                'rejected_total' => Job::where('review_status', 'rejected')->count(),
                'expired_total'  => Job::where('publication_status', 'expired')->count(),
            ],
        ];
    }

    /**
     * ADM-002 (API-ADM-04): Danh sách tin tuyển dụng đang chờ duyệt.
     */
    public function listPendingJobs(array $filters = []): LengthAwarePaginator
    {
        $this->syncExpirations()->syncExpiredJobs();

        $pageSize = (int) ($filters['page_size'] ?? 10);

        return Job::query()
            ->with([
                'company:id,company_name,verification_status',
                'jobGroup:id,name',
                'employmentType:id,name',
                'workMode:id,name',
                'seniorityLevel:id,name',
            ])
            ->where(function ($q) {
                $q->where('review_status', 'pending')
                    ->orWhereNotNull('pending_revision_payload');
            })
            ->orderBy('id')
            ->paginate($pageSize);
    }

    /**
     * ADM-002 (API-ADM-05): Admin xem chi tiết bất kỳ tin tuyển dụng nào (không giới hạn public scope).
     */
    public function showJob(int $jobId): Job
    {
        $this->syncExpirations()->syncExpiredJobs(null, $jobId);

        return Job::query()
            ->with([
                'company:id,user_id,company_name,verification_status',
                'jobGroup:id,name',
                'employmentType:id,name',
                'workMode:id,name',
                'seniorityLevel:id,name',
                'skills:id,name',
            ])
            ->findOrFail($jobId);
    }

    /**
     * ADM-002 (API-ADM-06): Admin duyệt hoặc từ chối tin tuyển dụng.
     */
    public function reviewJob(User $admin, int $jobId, string $decision, ?string $reason = null): Job
    {
        return DB::transaction(function () use ($admin, $jobId, $decision, $reason) {
            /** @var Job $job */
            $job = Job::with('company')
                ->where('id', $jobId)
                ->lockForUpdate()
                ->firstOrFail();

            $isPending = $job->review_status === 'pending';
            $hasRevision = $job->hasPendingRevision();
            $isHiddenApproved = $job->review_status === 'approved' && $job->publication_status === 'hidden';

            if ($decision === 'approve' && !$isPending && !$hasRevision) {
                throw new HttpException(409, 'STATE_CONFLICT: Chỉ có thể kiểm duyệt tin đang ở trạng thái chờ duyệt (pending) hoặc có bản chỉnh sửa chờ duyệt.');
            }

            if (in_array($decision, ['reject', 'request_changes'], true) && !$isPending && !$hasRevision && !$isHiddenApproved) {
                throw new HttpException(409, 'STATE_CONFLICT: Chỉ có thể từ chối hoặc yêu cầu cải thiện tin đang chờ duyệt, có bản sửa chờ duyệt hoặc đang bị ẩn.');
            }

            // Nhánh 1: Duyệt / Từ chối / Yêu cầu cải thiện bản chỉnh sửa của tin đang công khai (BR-JOB-04)
            if ($job->review_status === 'approved' && $hasRevision) {
                $payload = $job->pending_revision_payload;

                if ($decision === 'approve') {
                    if (!$job->company || $job->company->verification_status !== 'verified') {
                        throw new HttpException(409, 'STATE_CONFLICT: Không thể duyệt bản sửa vì doanh nghiệp sở hữu chưa được xác minh.');
                    }

                    $newExpiresAt = !empty($payload['expires_at']) ? Carbon::parse($payload['expires_at']) : null;
                    if ($newExpiresAt !== null && $newExpiresAt->lte(now())) {
                        throw new HttpException(409, 'STATE_CONFLICT: Không thể duyệt bản sửa vì hạn nộp hồ sơ đã quá hạn.');
                    }

                    $job->title              = $payload['title'];
                    $job->description        = $payload['description'];
                    $job->requirements_text  = $payload['requirements_text'];
                    $job->job_group_id       = (int) $payload['job_group_id'];
                    $job->employment_type_id = (int) $payload['employment_type_id'];
                    $job->work_mode_id       = (int) $payload['work_mode_id'];
                    $job->seniority_level_id = (int) $payload['seniority_level_id'];
                    $job->expires_at         = $newExpiresAt;

                    $job->pending_revision_payload      = null;
                    $job->pending_revision_submitted_at = null;
                    $job->revision_rejection_reason     = null;
                    $job->reviewed_by                   = $admin->id;
                    $job->reviewed_at                   = now();
                    $job->save();

                    $this->syncJobSkills(
                        $job->id,
                        $payload['required_skill_ids'] ?? [],
                        $payload['preferred_skill_ids'] ?? []
                    );

                    Notification::create([
                        'user_id'      => $job->company->user_id,
                        'event_type'   => 'job.revision_approved',
                        'content'      => "Bản chỉnh sửa cho tin tuyển dụng \"{$job->title}\" đã được phê duyệt và cập nhật công khai.",
                        'related_type' => 'job',
                        'related_id'   => $job->id,
                        'created_at'   => now(),
                    ]);
                } else {
                    $cleanReason = trim((string) $reason);
                    if ($cleanReason === '') {
                        throw new HttpException(422, 'Vui lòng nhập lý do từ chối hoặc yêu cầu cải thiện bản chỉnh sửa.');
                    }

                    $job->pending_revision_payload      = null;
                    $job->pending_revision_submitted_at = null;
                    $job->revision_rejection_reason     = $cleanReason;
                    $job->save();

                    $isReqChanges = $decision === 'request_changes';
                    Notification::create([
                        'user_id'      => $job->company->user_id,
                        'event_type'   => $isReqChanges ? 'job.changes_requested' : 'job.revision_rejected',
                        'content'      => $isReqChanges
                            ? "Quản trị viên yêu cầu cải thiện bản sửa tin \"{$job->title}\". Lý do: {$cleanReason}. Vui lòng chỉnh sửa và gửi duyệt lại."
                            : "Bản chỉnh sửa cho tin \"{$job->title}\" bị từ chối (bản tin cũ vẫn đang hiển thị). Lý do: {$cleanReason}",
                        'related_type' => 'job',
                        'related_id'   => $job->id,
                        'created_at'   => now(),
                    ]);
                }

                return $job->fresh();
            }

            // Nhánh 2: Duyệt / Từ chối / Yêu cầu cải thiện tin mới (pending) hoặc tin đang ẩn (approved + hidden)
            if ($decision === 'approve') {
                if (!$job->company || $job->company->verification_status !== 'verified') {
                    throw new HttpException(409, 'STATE_CONFLICT: Không thể duyệt tin vì doanh nghiệp sở hữu chưa được xác minh.');
                }

                if ($job->expires_at !== null && $job->expires_at->lte(now())) {
                    throw new HttpException(409, 'STATE_CONFLICT: Tin tuyển dụng đã quá hạn nộp hồ sơ, vui lòng yêu cầu doanh nghiệp cập nhật lại hạn nộp.');
                }

                $job->review_status                 = 'approved';
                $job->publication_status            = 'active';
                $job->rejection_reason              = null;
                $job->hidden_reason                 = null;
                $job->pending_revision_payload      = null;
                $job->pending_revision_submitted_at = null;
                $job->revision_rejection_reason     = null;
                $job->reviewed_by                   = $admin->id;
                $job->reviewed_at                   = now();
                $job->save();

                Notification::create([
                    'user_id'      => $job->company->user_id,
                    'event_type'   => 'job.approved',
                    'content'      => "Tin tuyển dụng \"{$job->title}\" của bạn đã được phê duyệt và hiển thị công khai.",
                    'related_type' => 'job',
                    'related_id'   => $job->id,
                    'created_at'   => now(),
                ]);
            } else {
                $cleanReason = trim((string) $reason);
                if ($cleanReason === '') {
                    throw new HttpException(422, 'Vui lòng nhập lý do từ chối hoặc yêu cầu cải thiện tin tuyển dụng.');
                }

                $job->review_status      = 'rejected';
                $job->publication_status = 'not_public';
                $job->rejection_reason   = $cleanReason;
                $job->hidden_reason      = null;
                $job->reviewed_by        = $admin->id;
                $job->reviewed_at        = now();
                $job->save();

                $isReqChanges = $decision === 'request_changes';
                Notification::create([
                    'user_id'      => $job->company->user_id,
                    'event_type'   => $isReqChanges ? 'job.changes_requested' : 'job.rejected',
                    'content'      => $isReqChanges
                        ? "Quản trị viên yêu cầu cải thiện tin \"{$job->title}\". Lý do: {$cleanReason}. Vui lòng chỉnh sửa và gửi duyệt lại."
                        : "Tin tuyển dụng \"{$job->title}\" đã bị từ chối. Lý do: {$cleanReason}.",
                    'related_type' => 'job',
                    'related_id'   => $job->id,
                    'created_at'   => now(),
                ]);
            }

            return $job->fresh();
        });
    }

    /**
     * ADM-002 (API-ADM-07): Admin ẩn tin tuyển dụng vi phạm đang công khai.
     */
    public function hideJob(User $admin, int $jobId, string $reason): Job
    {
        return DB::transaction(function () use ($jobId, $reason) {
            /** @var Job $job */
            $job = Job::with('company')
                ->where('id', $jobId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($job->publication_status !== 'active') {
                throw new HttpException(409, 'STATE_CONFLICT: Chỉ có thể ẩn tin đang ở trạng thái hoạt động (active).');
            }

            $cleanReason = trim($reason);
            $job->publication_status            = 'hidden';
            $job->hidden_reason                 = $cleanReason;
            $job->pending_revision_payload      = null;
            $job->pending_revision_submitted_at = null;
            $job->save();

            if ($job->company) {
                Notification::create([
                    'user_id'      => $job->company->user_id,
                    'event_type'   => 'job.hidden',
                    'content'      => "Tin tuyển dụng \"{$job->title}\" đã bị quản trị viên ẩn. Lý do: {$cleanReason}",
                    'related_type' => 'job',
                    'related_id'   => $job->id,
                    'created_at'   => now(),
                ]);
            }

            return $job->fresh();
        });
    }

    /**
     * Gỡ ẩn / Mở hiển thị lại tin tuyển dụng đã duyệt (publication_status: hidden -> active).
     */
    public function unhideJob(User $admin, int $jobId, ?string $note = null): Job
    {
        return DB::transaction(function () use ($admin, $jobId, $note) {
            /** @var Job $job */
            $job = Job::with('company')
                ->where('id', $jobId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($job->publication_status !== 'hidden') {
                throw new HttpException(409, 'STATE_CONFLICT: Chỉ có thể mở hiển thị lại các tin đang ở trạng thái bị ẩn (hidden).');
            }

            if ($job->review_status !== 'approved') {
                throw new HttpException(409, 'STATE_CONFLICT: Tin tuyển dụng chưa được phê duyệt nội dung nên không thể mở hiển thị công khai.');
            }

            if (!$job->company || $job->company->verification_status !== 'verified') {
                throw new HttpException(409, 'STATE_CONFLICT: Không thể mở hiển thị lại tin khi doanh nghiệp sở hữu chưa được xác minh.');
            }

            if ($job->expires_at !== null && $job->expires_at->isPast()) {
                throw new HttpException(409, 'STATE_CONFLICT: Tin tuyển dụng đã quá hạn nộp hồ sơ nên không thể mở hiển thị lại.');
            }

            $job->publication_status = 'active';
            $job->hidden_reason      = null;
            $job->reviewed_by        = $admin->id;
            $job->reviewed_at        = now();
            $job->save();

            $cleanNote = $note !== null ? trim($note) : '';
            $content = "Tin tuyển dụng \"{$job->title}\" đã được quản trị viên mở hiển thị công khai trở lại.";
            if ($cleanNote !== '') {
                $content .= " Ghi chú: {$cleanNote}";
            }

            if ($job->company) {
                Notification::create([
                    'user_id'      => $job->company->user_id,
                    'event_type'   => 'job.unhidden',
                    'content'      => $content,
                    'related_type' => 'job',
                    'related_id'   => $job->id,
                    'created_at'   => now(),
                ]);
            }

            return $job->fresh([
                'company:id,user_id,company_name,verification_status',
                'jobGroup:id,name',
                'employmentType:id,name',
                'workMode:id,name',
                'seniorityLevel:id,name',
                'skills:id,name',
            ]);
        });
    }

    /**
     * ADM-003 (API-ADM-08): Thống kê tổng quan 4 chỉ số cốt lõi trực tiếp từ MySQL.
     */
    public function dashboard(): array
    {
        return [
            'users_total'          => User::count(),
            'companies_unverified' => Company::where('verification_status', 'unverified')->count(),
            'jobs_pending'         => Job::where('review_status', 'pending')
                ->orWhereNotNull('pending_revision_payload')
                ->count(),
            'applications_total'   => Application::count(),
        ];
    }

    private function syncJobSkills(int $jobId, array $requiredIds, array $preferredIds): void
    {
        JobSkill::where('job_id', $jobId)->delete();

        $rows = [];
        foreach (array_unique($requiredIds) as $skillId) {
            $rows[] = [
                'job_id'           => $jobId,
                'skill_id'         => (int) $skillId,
                'requirement_type' => 'required',
            ];
        }
        foreach (array_unique($preferredIds) as $skillId) {
            $rows[] = [
                'job_id'           => $jobId,
                'skill_id'         => (int) $skillId,
                'requirement_type' => 'preferred',
            ];
        }

        if (!empty($rows)) {
            JobSkill::insert($rows);
        }
    }
}
