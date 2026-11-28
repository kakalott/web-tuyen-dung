<?php

namespace App\Services;

use App\Models\Interview;
use App\Models\Job;
use App\Models\Notification;
use App\Support\DomainStates;
use Illuminate\Support\Facades\DB;

class ExpirationSyncService
{
    /**
     * Đồng bộ toàn bộ tin tuyển dụng và lịch phỏng vấn đã quá hạn.
     */
    public function syncAll(): array
    {
        return [
            'expired_jobs'       => $this->syncExpiredJobs(),
            'expired_interviews' => $this->syncExpiredInterviews(),
        ];
    }

    /**
     * Chuyển các tin tuyển dụng active đã quá expires_at sang expired.
     * Giữ nguyên review_status và applications hiện có (BR-JOB-06).
     */
    public function syncExpiredJobs(?int $companyId = null, ?int $jobId = null): int
    {
        return DB::transaction(function () use ($companyId, $jobId) {
            $query = Job::query()
                ->where('publication_status', DomainStates::JOB_PUB_ACTIVE)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now());

            if ($companyId !== null) {
                $query->where('company_id', $companyId);
            }

            if ($jobId !== null) {
                $query->where('id', $jobId);
            }

            $jobs = $query
                ->with(['company:id,user_id,company_name'])
                ->lockForUpdate()
                ->get();

            if ($jobs->isEmpty()) {
                return 0;
            }

            $now = now();

            foreach ($jobs as $job) {
                $job->publication_status = DomainStates::JOB_PUB_EXPIRED;
                $job->pending_revision_payload = null;
                $job->pending_revision_submitted_at = null;
                $job->save();

                $companyUserId = $job->company?->user_id;
                if ($companyUserId) {
                    Notification::create([
                        'user_id'      => $companyUserId,
                        'event_type'   => 'job.expired',
                        'content'      => "Tin tuyển dụng \"{$job->title}\" đã hết hạn hiển thị. Bạn có thể gia hạn hạn nộp và gửi duyệt lại nếu cần.",
                        'related_type' => 'job',
                        'related_id'   => $job->id,
                        'created_at'   => $now,
                    ]);
                }
            }

            return $jobs->count();
        });
    }

    /**
     * Chuyển các lịch phỏng vấn scheduled đã quá hạn (scheduled_at <= now - grace) sang expired.
     * Không tự động thay đổi applications.status (BR-INT-05).
     */
    public function syncExpiredInterviews(
        ?int $applicationId = null,
        ?int $companyId = null,
        ?int $candidateUserId = null
    ): int {
        $graceMinutes = max(0, (int) config('app.interview_expire_grace_minutes', 0));
        $cutoff = now()->subMinutes($graceMinutes);

        return DB::transaction(function () use ($cutoff, $applicationId, $companyId, $candidateUserId) {
            $query = Interview::query()
                ->where('status', DomainStates::INT_SCHEDULED)
                ->where('scheduled_at', '<=', $cutoff);

            if ($applicationId !== null) {
                $query->where('application_id', $applicationId);
            }

            if ($companyId !== null) {
                $query->whereHas('application.job', fn ($q) => $q->where('company_id', $companyId));
            }

            if ($candidateUserId !== null) {
                $query->whereHas('application.candidateProfile', fn ($q) => $q->where('user_id', $candidateUserId));
            }

            $interviews = $query
                ->with(['application.job.company:id,user_id,company_name', 'application.candidateProfile:id,user_id'])
                ->lockForUpdate()
                ->get();

            if ($interviews->isEmpty()) {
                return 0;
            }

            $now = now();

            foreach ($interviews as $interview) {
                $interview->status = DomainStates::INT_EXPIRED;
                $interview->save();

                $jobTitle = $interview->application?->job?->title ?? 'Tin tuyển dụng';
                $scheduledStr = $interview->scheduled_at?->timezone(config('app.timezone', 'Asia/Ho_Chi_Minh'))->format('d/m/Y H:i') ?? '';

                $companyUserId = $interview->application?->job?->company?->user_id;
                if ($companyUserId) {
                    Notification::create([
                        'user_id'      => $companyUserId,
                        'event_type'   => 'interview.expired',
                        'content'      => "Lịch phỏng vấn cho tin \"{$jobTitle}\" lúc {$scheduledStr} đã quá thời gian dự kiến. Vui lòng cập nhật kết quả hoặc tạo lịch mới.",
                        'related_type' => 'interview',
                        'related_id'   => $interview->id,
                        'created_at'   => $now,
                    ]);
                }

                $candUserId = $interview->application?->candidateProfile?->user_id;
                if ($candUserId) {
                    Notification::create([
                        'user_id'      => $candUserId,
                        'event_type'   => 'interview.expired',
                        'content'      => "Lịch phỏng vấn cho vị trí \"{$jobTitle}\" lúc {$scheduledStr} đã qua thời gian dự kiến.",
                        'related_type' => 'interview',
                        'related_id'   => $interview->id,
                        'created_at'   => $now,
                    ]);
                }
            }

            return $interviews->count();
        });
    }
}
