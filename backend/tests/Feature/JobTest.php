<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\EmploymentType;
use App\Models\Job;
use App\Models\JobGroup;
use App\Models\SeniorityLevel;
use App\Models\Skill;
use App\Models\User;
use App\Models\WorkMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $user = new User();
        $user->name = 'System Admin';
        $user->email = 'admin@system.local';
        $user->password = bcrypt('Password123!');
        $user->role = 'admin';
        $user->account_status = 'active';
        $user->save();

        return $user;
    }

    private function createCompanyActor(string $email, string $verificationStatus = 'verified'): array
    {
        $user = new User();
        $user->name = 'HR Manager';
        $user->email = $email;
        $user->password = bcrypt('Password123!');
        $user->role = 'company';
        $user->account_status = 'active';
        $user->save();

        $company = new Company();
        $company->user_id = $user->id;
        $company->company_name = 'Tech Company ' . $user->id;
        $company->description = 'Software engineering company';
        $company->website_url = 'https://example.com';
        $company->verification_status = $verificationStatus;
        $company->verified_at = $verificationStatus === 'verified' ? now() : null;
        $company->save();

        return [$user, $company];
    }

    private function seedCatalogFixtures(): array
    {
        $jobGroup = JobGroup::create(['name' => 'Software Development', 'is_active' => true]);
        $empType  = EmploymentType::create(['name' => 'Full-time', 'is_active' => true]);
        $workMode = WorkMode::create(['name' => 'Hybrid', 'is_active' => true]);
        $seniority = SeniorityLevel::create(['name' => 'Middle', 'is_active' => true]);
        $inactiveWorkMode = WorkMode::create(['name' => 'Legacy Mode', 'is_active' => false]);

        $skillReq = Skill::create([
            'name'            => 'Laravel',
            'normalized_name' => 'laravel',
            'is_active'       => true,
        ]);

        $skillPref = Skill::create([
            'name'            => 'Vue.js',
            'normalized_name' => 'vue.js',
            'is_active'       => true,
        ]);

        return compact('jobGroup', 'empType', 'workMode', 'seniority', 'inactiveWorkMode', 'skillReq', 'skillPref');
    }

    private function validJobPayload(array $cat, array $overrides = []): array
    {
        return array_merge([
            'title'               => 'Senior Backend Laravel Engineer',
            'description'         => 'Build scalable RESTful APIs and AI recruitment microservices.',
            'requirements_text'   => '3+ years with PHP/Laravel and MySQL.',
            'job_group_id'        => $cat['jobGroup']->id,
            'employment_type_id'  => $cat['empType']->id,
            'work_mode_id'        => $cat['workMode']->id,
            'seniority_level_id'  => $cat['seniority']->id,
            'expires_at'          => now()->addDays(14)->toIso8601String(),
            'required_skill_ids'  => [$cat['skillReq']->id],
            'preferred_skill_ids' => [$cat['skillPref']->id],
        ], $overrides);
    }

    /**
     * TC-JOB-01: Unverified company is blocked from creating jobs (403 FORBIDDEN).
     */
    public function test_unverified_company_cannot_create_job(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$unverifiedUser] = $this->createCompanyActor('unverified@company.com', 'unverified');

        Sanctum::actingAs($unverifiedUser);

        $response = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat));

        $response->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN')
            ->assertJsonStructure(['error' => ['code', 'message', 'fields'], 'request_id']);
    }

    /**
     * TC-JOB-02: Verified company creates job (pending/not_public) & validates skill overlap / inactive lookup.
     */
    public function test_verified_company_creates_job_and_validates_inputs(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser, $company] = $this->createCompanyActor('verified@company.com', 'verified');

        Sanctum::actingAs($companyUser);

        // 1. Overlapping required & preferred skills -> 422
        $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, [
            'required_skill_ids'  => [$cat['skillReq']->id],
            'preferred_skill_ids' => [$cat['skillReq']->id],
        ]))->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // 2. Inactive work_mode_id -> 422
        $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, [
            'work_mode_id' => $cat['inactiveWorkMode']->id,
        ]))->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // 3. Valid payload -> 201 with pending / not_public
        $res = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat));

        $res->assertStatus(201)
            ->assertJsonPath('data.review_status', 'pending')
            ->assertJsonPath('data.publication_status', 'not_public')
            ->assertJsonCount(2, 'data.skills');

        $jobId = $res->json('data.id');

        $this->assertDatabaseHas('jobs', [
            'id'                 => $jobId,
            'company_id'         => $company->id,
            'review_status'      => 'pending',
            'publication_status' => 'not_public',
        ]);

        $this->assertDatabaseHas('job_skills', [
            'job_id'           => $jobId,
            'skill_id'         => $cat['skillReq']->id,
            'requirement_type' => 'required',
        ]);

        $this->assertDatabaseHas('job_skills', [
            'job_id'           => $jobId,
            'skill_id'         => $cat['skillPref']->id,
            'requirement_type' => 'preferred',
        ]);
    }

    /**
     * TC-JOB-03 & TC-ADM-02: Admin moderation lifecycle (reject requires reason, approve -> active, hide -> hidden).
     */
    public function test_admin_moderation_approve_reject_and_hide_lifecycle(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser, $company] = $this->createCompanyActor('hr@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobAId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Job Reject Test']))
            ->json('data.id');
        $jobBId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Job Approve & Hide Test']))
            ->json('data.id');

        Sanctum::actingAs($admin);

        // 1. Admin lists pending jobs (API-ADM-04) & views detail (API-ADM-05)
        $this->getJson('/api/v1/admin/jobs/pending')
            ->assertStatus(200)
            ->assertJsonPath('data.pagination.total', 2);

        $this->getJson("/api/v1/admin/jobs/{$jobAId}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $jobAId);

        // 2. Reject without reason -> 422
        $this->patchJson("/api/v1/admin/jobs/{$jobAId}/review", [
            'decision' => 'reject',
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        // 3. Reject with reason -> rejected / not_public + notification
        $this->patchJson("/api/v1/admin/jobs/{$jobAId}/review", [
            'decision' => 'reject',
            'reason'   => 'Mô tả công việc thiếu thông tin yêu cầu chuyên môn.',
        ])->assertStatus(200)
            ->assertJsonPath('data.review_status', 'rejected')
            ->assertJsonPath('data.publication_status', 'not_public')
            ->assertJsonPath('data.rejection_reason', 'Mô tả công việc thiếu thông tin yêu cầu chuyên môn.');

        $this->assertDatabaseHas('notifications', [
            'user_id'      => $companyUser->id,
            'event_type'   => 'job.rejected',
            'related_type' => 'job',
            'related_id'   => $jobAId,
        ]);

        // 4. Approve job B -> approved / active + notification
        $this->patchJson("/api/v1/admin/jobs/{$jobBId}/review", [
            'decision' => 'approve',
        ])->assertStatus(200)
            ->assertJsonPath('data.review_status', 'approved')
            ->assertJsonPath('data.publication_status', 'active');

        $this->assertDatabaseHas('notifications', [
            'user_id'      => $companyUser->id,
            'event_type'   => 'job.approved',
            'related_type' => 'job',
            'related_id'   => $jobBId,
        ]);

        // 5. Hide job B -> hidden + hidden_reason + notification
        $this->patchJson("/api/v1/admin/jobs/{$jobBId}/hide", [
            'reason' => 'Tin tuyển dụng vi phạm chính sách nội dung.',
        ])->assertStatus(200)
            ->assertJsonPath('data.publication_status', 'hidden')
            ->assertJsonPath('data.hidden_reason', 'Tin tuyển dụng vi phạm chính sách nội dung.');

        $this->assertDatabaseHas('notifications', [
            'user_id'      => $companyUser->id,
            'event_type'   => 'job.hidden',
            'related_type' => 'job',
            'related_id'   => $jobBId,
        ]);
    }

    /**
     * TC-JOB-04: Editing main content fields of an approved job resets it to pending / not_public.
     */
    public function test_editing_main_fields_of_approved_job_resets_to_pending(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('hr@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);

        // Verify job is publicly visible before edit
        $this->getJson("/api/v1/jobs/{$jobId}")->assertStatus(200);

        // Company edits title / description -> keeps approved / active public version and saves pending_revision
        Sanctum::actingAs($companyUser);
        $updateRes = $this->patchJson("/api/v1/company/jobs/{$jobId}", $this->validJobPayload($cat, [
            'title' => 'Updated Principal Laravel Architect',
        ]));

        $updateRes->assertStatus(200)
            ->assertJsonPath('data.review_status', 'approved')
            ->assertJsonPath('data.publication_status', 'active')
            ->assertJsonPath('data.has_pending_revision', true)
            ->assertJsonPath('data.pending_revision.title', 'Updated Principal Laravel Architect');

        // Public detail must STILL return 200 with OLD title while revision is pending
        $this->getJson("/api/v1/jobs/{$jobId}")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Senior Backend Laravel Engineer')
            ->assertJsonMissing(['pending_revision', 'has_pending_revision']);
    }

    /**
     * TC-JOB-05 & TC-JOB-06: Public search & detail only expose approved + active + non-expired jobs.
     */
    public function test_public_search_and_detail_enforce_strict_visibility_rules(): void
    {
        $cat = $this->seedCatalogFixtures();
        [, $company] = $this->createCompanyActor('hr@company.com', 'verified');

        $baseAttrs = [
            'company_id'         => $company->id,
            'description'        => 'Backend role description',
            'requirements_text'  => 'PHP & MySQL',
            'job_group_id'       => $cat['jobGroup']->id,
            'employment_type_id' => $cat['empType']->id,
            'work_mode_id'       => $cat['workMode']->id,
            'seniority_level_id' => $cat['seniority']->id,
        ];

        $createJob = function (array $attrs): Job {
            $j = new Job();
            foreach ($attrs as $k => $v) {
                $j->{$k} = $v;
            }
            $j->save();
            return $j;
        };

        // 5 jobs that MUST NOT be public
        $pendingJob = $createJob(array_merge($baseAttrs, [
            'title' => 'Pending Job', 'review_status' => 'pending', 'publication_status' => 'not_public', 'expires_at' => now()->addDays(5),
        ]));
        $rejectedJob = $createJob(array_merge($baseAttrs, [
            'title' => 'Rejected Job', 'review_status' => 'rejected', 'publication_status' => 'not_public', 'rejection_reason' => 'Secret reject note', 'expires_at' => now()->addDays(5),
        ]));
        $closedJob = $createJob(array_merge($baseAttrs, [
            'title' => 'Closed Job', 'review_status' => 'approved', 'publication_status' => 'closed', 'expires_at' => now()->addDays(5),
        ]));
        $hiddenJob = $createJob(array_merge($baseAttrs, [
            'title' => 'Hidden Job', 'review_status' => 'approved', 'publication_status' => 'hidden', 'hidden_reason' => 'Secret hidden note', 'expires_at' => now()->addDays(5),
        ]));
        $expiredJob = $createJob(array_merge($baseAttrs, [
            'title' => 'Expired Job', 'review_status' => 'approved', 'publication_status' => 'active', 'expires_at' => now()->subDay(),
        ]));

        // 1 valid public job
        $publicJob = $createJob(array_merge($baseAttrs, [
            'title' => 'Valid Public Laravel Job', 'review_status' => 'approved', 'publication_status' => 'active', 'expires_at' => now()->addDay(),
        ]));

        // 1. Public list (API-JOB-01) returns ONLY the 1 valid job
        $listRes = $this->getJson('/api/v1/jobs?keyword=Job');
        $listRes->assertStatus(200)
            ->assertJsonPath('data.pagination.total', 1)
            ->assertJsonPath('data.items.0.id', $publicJob->id)
            ->assertJsonMissingPath('data.items.0.rejection_reason')
            ->assertJsonMissingPath('data.items.0.hidden_reason');

        // 2. Public detail (API-JOB-02) returns 200 for valid job & 404 for all 5 non-public jobs
        $this->getJson("/api/v1/jobs/{$publicJob->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $publicJob->id)
            ->assertJsonMissingPath('data.rejection_reason')
            ->assertJsonMissingPath('data.hidden_reason');

        foreach ([$pendingJob, $rejectedJob, $closedJob, $hiddenJob, $expiredJob] as $hiddenItem) {
            $this->getJson("/api/v1/jobs/{$hiddenItem->id}")->assertStatus(404);
        }

        // 3. Public catalog lookups (API-CAT-06) returns only active items
        $this->getJson('/api/v1/catalog/lookups')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.work_modes')
            ->assertJsonPath('data.work_modes.0.id', $cat['workMode']->id);
    }

    /**
     * TC-JOB-07 & TC-JOB-08: Company closes active job & cross-company IDOR is blocked.
     */
    public function test_close_job_and_cross_company_idor_protection(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyAUser] = $this->createCompanyActor('comp_a@company.com', 'verified');
        [$companyBUser] = $this->createCompanyActor('comp_b@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyAUser);
        $jobAId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobAId}/review", ['decision' => 'approve'])->assertStatus(200);

        // Company B attempts IDOR view, update, and close on Company A's job -> 403 FORBIDDEN
        Sanctum::actingAs($companyBUser);
        $this->getJson("/api/v1/company/jobs/{$jobAId}")->assertStatus(403);
        $this->patchJson("/api/v1/company/jobs/{$jobAId}", $this->validJobPayload($cat))->assertStatus(403);
        $this->postJson("/api/v1/company/jobs/{$jobAId}/close")->assertStatus(403);

        // Company A closes its active job -> 200 closed
        Sanctum::actingAs($companyAUser);
        $this->postJson("/api/v1/company/jobs/{$jobAId}/close")
            ->assertStatus(200)
            ->assertJsonPath('data.review_status', 'approved')
            ->assertJsonPath('data.publication_status', 'closed');

        // Closing again -> 409 STATE_CONFLICT
        $this->postJson("/api/v1/company/jobs/{$jobAId}/close")->assertStatus(409);

        // Closed job is removed from public search & detail
        $this->getJson('/api/v1/jobs')->assertJsonPath('data.pagination.total', 0);
        $this->getJson("/api/v1/jobs/{$jobAId}")->assertStatus(404);
    }

    /**
     * TC-JOB-09: Tạo tin không gửi skill IDs -> tự động trích xuất từ JD vào job_skills.
     */
    public function test_company_creates_job_without_skill_ids_and_auto_extracts_from_jd(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('auto_extract@company.com', 'verified');

        Sanctum::actingAs($companyUser);

        $payload = $this->validJobPayload($cat, [
            'title'             => 'Senior Laravel Engineer',
            'description'       => 'Tham gia xây dựng giao diện cùng Vue.js.',
            'requirements_text' => 'Có kinh nghiệm thực chiến Laravel từ 2 năm.',
        ]);
        unset($payload['required_skill_ids'], $payload['preferred_skill_ids']);

        $res = $this->postJson('/api/v1/company/jobs', $payload);
        $res->assertStatus(201);

        $jobId = $res->json('data.id');

        $this->assertDatabaseHas('job_skills', [
            'job_id'           => $jobId,
            'skill_id'         => $cat['skillReq']->id,
            'requirement_type' => 'required',
        ]);
        $this->assertDatabaseHas('job_skills', [
            'job_id'           => $jobId,
            'skill_id'         => $cat['skillPref']->id,
            'requirement_type' => 'preferred',
        ]);
    }

    /**
     * TC-JOB-10: Sửa requirements_text của tin đã approved -> chuyển về pending/not_public và sync lại job_skills.
     */
    public function test_updating_requirements_of_approved_job_resets_status_and_resyncs_skills(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('update_extract@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $createPayload = $this->validJobPayload($cat, [
            'title'             => 'Laravel Developer',
            'description'       => 'Phát triển API.',
            'requirements_text' => 'Thành thạo Laravel.',
        ]);
        unset($createPayload['required_skill_ids'], $createPayload['preferred_skill_ids']);

        $jobId = $this->postJson('/api/v1/company/jobs', $createPayload)->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);

        Sanctum::actingAs($companyUser);
        $updatePayload = $this->validJobPayload($cat, [
            'title'             => 'Frontend Engineer',
            'description'       => 'Phát triển sản phẩm web.',
            'requirements_text' => 'Thành thạo Vue.js từ 2 năm.',
        ]);
        unset($updatePayload['required_skill_ids'], $updatePayload['preferred_skill_ids']);

        $updateRes = $this->patchJson("/api/v1/company/jobs/{$jobId}", $updatePayload);
        $updateRes->assertStatus(200)
            ->assertJsonPath('data.review_status', 'approved')
            ->assertJsonPath('data.publication_status', 'active')
            ->assertJsonPath('data.has_pending_revision', true);

        // Live job_skills vẫn giữ nguyên kỹ năng cũ cho đến khi Admin duyệt bản sửa
        $this->assertDatabaseHas('job_skills', [
            'job_id'           => $jobId,
            'skill_id'         => $cat['skillReq']->id,
            'requirement_type' => 'required',
        ]);

        // Admin duyệt bản sửa -> đồng bộ job_skills mới
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);

        $this->assertDatabaseMissing('job_skills', [
            'job_id'   => $jobId,
            'skill_id' => $cat['skillReq']->id,
        ]);
        $this->assertDatabaseHas('job_skills', [
            'job_id'           => $jobId,
            'skill_id'         => $cat['skillPref']->id,
            'requirement_type' => 'required',
        ]);
    }

    public function test_editing_approved_active_job_keeps_old_version_public_and_creates_pending_revision(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('rev_keep@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, [
            'title'       => 'Old Public Job Title',
            'description' => 'Old public description.',
        ]))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);

        Sanctum::actingAs($companyUser);
        $this->patchJson("/api/v1/company/jobs/{$jobId}", $this->validJobPayload($cat, [
            'title'       => 'New Proposed Title',
            'description' => 'New proposed description.',
            'expires_at'  => now()->addDays(30)->toIso8601String(),
        ]))->assertStatus(200)
           ->assertJsonPath('data.review_status', 'approved')
           ->assertJsonPath('data.publication_status', 'active')
           ->assertJsonPath('data.has_pending_revision', true);

        // Public API vẫn trả 200 với nội dung cũ, không lộ bản nháp
        $this->getJson('/api/v1/jobs')
            ->assertStatus(200)
            ->assertJsonPath('data.items.0.title', 'Old Public Job Title');

        $this->getJson("/api/v1/jobs/{$jobId}")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Old Public Job Title')
            ->assertJsonPath('data.description', 'Old public description.')
            ->assertJsonMissing(['pending_revision', 'has_pending_revision']);

        // Admin pending list chứa tin này với has_pending_revision = true
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/jobs/pending')
            ->assertStatus(200)
            ->assertJsonPath('data.items.0.id', $jobId)
            ->assertJsonPath('data.items.0.has_pending_revision', true);
    }

    public function test_admin_approve_revision_applies_new_content_and_keeps_job_active(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('rev_approve@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, [
            'title' => 'Initial Title',
        ]))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);

        Sanctum::actingAs($companyUser);
        $this->patchJson("/api/v1/company/jobs/{$jobId}", $this->validJobPayload($cat, [
            'title' => 'Approved Revised Title',
        ]))->assertStatus(200);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])
            ->assertStatus(200)
            ->assertJsonPath('data.review_status', 'approved')
            ->assertJsonPath('data.publication_status', 'active');

        $this->getJson("/api/v1/jobs/{$jobId}")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Approved Revised Title');

        $job = Job::findOrFail($jobId);
        $this->assertNull($job->pending_revision_payload);
        $this->assertDatabaseHas('notifications', [
            'user_id'    => $companyUser->id,
            'event_type' => 'job.revision_approved',
            'related_id' => $jobId,
        ]);
    }

    public function test_admin_reject_revision_discards_draft_and_keeps_old_job_public(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('rev_reject@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, [
            'title' => 'Stable Public Title',
        ]))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);

        Sanctum::actingAs($companyUser);
        $this->patchJson("/api/v1/company/jobs/{$jobId}", $this->validJobPayload($cat, [
            'title' => 'Rejected Draft Title',
        ]))->assertStatus(200);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", [
            'decision' => 'reject',
            'reason'   => 'Nội dung sửa chưa rõ',
        ])->assertStatus(200);

        $this->getJson("/api/v1/jobs/{$jobId}")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Stable Public Title');

        $job = Job::findOrFail($jobId);
        $this->assertNull($job->pending_revision_payload);
        $this->assertSame('Nội dung sửa chưa rõ', $job->revision_rejection_reason);
        $this->assertDatabaseHas('notifications', [
            'user_id'    => $companyUser->id,
            'event_type' => 'job.revision_rejected',
            'related_id' => $jobId,
        ]);
    }

    public function test_closing_or_hiding_job_clears_pending_revision(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('rev_clear@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $job1 = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');
        $job2 = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$job1}/review", ['decision' => 'approve'])->assertStatus(200);
        $this->patchJson("/api/v1/admin/jobs/{$job2}/review", ['decision' => 'approve'])->assertStatus(200);

        Sanctum::actingAs($companyUser);
        $this->patchJson("/api/v1/company/jobs/{$job1}", $this->validJobPayload($cat, ['title' => 'Draft 1']))->assertStatus(200);
        $this->patchJson("/api/v1/company/jobs/{$job2}", $this->validJobPayload($cat, ['title' => 'Draft 2']))->assertStatus(200);

        // Đóng job1 -> xóa nháp
        $this->postJson("/api/v1/company/jobs/{$job1}/close")->assertStatus(200);
        $this->assertNull(Job::findOrFail($job1)->pending_revision_payload);

        // Admin ẩn job2 -> xóa nháp
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$job2}/hide", ['reason' => 'Vi phạm'])->assertStatus(200);
        $this->assertNull(Job::findOrFail($job2)->pending_revision_payload);

        // Hàng chờ Admin không còn tin nào
        $this->getJson('/api/v1/admin/jobs/pending')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data.items');
    }

    public function test_admin_can_unhide_approved_hidden_job_of_verified_company(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('unhide_ok@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/hide", ['reason' => 'Tạm ẩn kiểm tra'])->assertStatus(200);

        $this->getJson('/api/v1/jobs')->assertJsonCount(0, 'data.items');

        $res = $this->patchJson("/api/v1/admin/jobs/{$jobId}/unhide", ['note' => 'Đã khắc phục xong']);
        $res->assertStatus(200)
            ->assertJsonPath('data.publication_status', 'active')
            ->assertJsonPath('data.hidden_reason', null);

        $this->getJson('/api/v1/jobs')->assertJsonCount(1, 'data.items');
        $this->assertDatabaseHas('notifications', [
            'user_id'    => $companyUser->id,
            'event_type' => 'job.unhidden',
            'related_id' => $jobId,
        ]);
    }

    public function test_admin_cannot_unhide_job_when_company_is_unverified(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser, $company] = $this->createCompanyActor('unhide_unver@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/hide", ['reason' => 'Ẩn tạm'])->assertStatus(200);

        $company->verification_status = 'unverified';
        $company->save();

        $this->patchJson("/api/v1/admin/jobs/{$jobId}/unhide")
            ->assertStatus(409);
    }

    public function test_admin_cannot_unhide_expired_job(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('unhide_exp@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/hide", ['reason' => 'Ẩn tạm'])->assertStatus(200);

        $job = Job::findOrFail($jobId);
        $job->expires_at = now()->subDay();
        $job->save();

        $this->patchJson("/api/v1/admin/jobs/{$jobId}/unhide")
            ->assertStatus(409);
    }

    public function test_admin_cannot_unhide_non_hidden_or_pending_job(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('unhide_invalid@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $pendingJobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');
        $activeJobId  = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$activeJobId}/review", ['decision' => 'approve'])->assertStatus(200);

        // Pending job -> 409
        $this->patchJson("/api/v1/admin/jobs/{$pendingJobId}/unhide")->assertStatus(409);
        // Active job -> 409
        $this->patchJson("/api/v1/admin/jobs/{$activeJobId}/unhide")->assertStatus(409);

        // Closed job -> 409
        Sanctum::actingAs($companyUser);
        $this->postJson("/api/v1/company/jobs/{$activeJobId}/close")->assertStatus(200);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$activeJobId}/unhide")->assertStatus(409);
    }

    public function test_admin_jobs_list_can_filter_hidden_jobs(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('list_hidden@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $pendingId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Pending Job']))->json('data.id');
        $hiddenId  = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Hidden Job']))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$hiddenId}/review", ['decision' => 'approve'])->assertStatus(200);
        $this->patchJson("/api/v1/admin/jobs/{$hiddenId}/hide", ['reason' => 'Vi phạm test'])->assertStatus(200);

        $res = $this->getJson('/api/v1/admin/jobs?status=hidden');
        $res->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $hiddenId)
            ->assertJsonPath('data.summary.pending_total', 1)
            ->assertJsonPath('data.summary.hidden_total', 1);
    }

    public function test_admin_can_request_changes_on_pending_and_hidden_job(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('req_changes@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $pendingId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Pending Req']))->json('data.id');
        $hiddenId  = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Hidden Req']))->json('data.id');

        Sanctum::actingAs($admin);
        // 1. Yêu cầu cải thiện tin pending -> thiếu reason bị 422
        $this->patchJson("/api/v1/admin/jobs/{$pendingId}/review", [
            'decision' => 'request_changes',
            'reason'   => '',
        ])->assertStatus(422);

        $this->patchJson("/api/v1/admin/jobs/{$pendingId}/review", [
            'decision' => 'request_changes',
            'reason'   => 'Cần ghi rõ mức lương và quyền lợi.',
        ])->assertStatus(200)
          ->assertJsonPath('data.review_status', 'rejected')
          ->assertJsonPath('data.publication_status', 'not_public')
          ->assertJsonPath('data.rejection_reason', 'Cần ghi rõ mức lương và quyền lợi.');

        $this->assertDatabaseHas('notifications', [
            'user_id'    => $companyUser->id,
            'event_type' => 'job.changes_requested',
            'related_id' => $pendingId,
        ]);

        // 2. Tin approved + hidden cũng gọi được request_changes (hoặc reject)
        $this->patchJson("/api/v1/admin/jobs/{$hiddenId}/review", ['decision' => 'approve'])->assertStatus(200);
        $this->patchJson("/api/v1/admin/jobs/{$hiddenId}/hide", ['reason' => 'Vi phạm từ khóa'])->assertStatus(200);

        $this->patchJson("/api/v1/admin/jobs/{$hiddenId}/review", [
            'decision' => 'request_changes',
            'reason'   => 'Vui lòng viết lại mô tả không chứa từ khóa cấm.',
        ])->assertStatus(200)
          ->assertJsonPath('data.review_status', 'rejected')
          ->assertJsonPath('data.publication_status', 'not_public')
          ->assertJsonPath('data.hidden_reason', null)
          ->assertJsonPath('data.rejection_reason', 'Vui lòng viết lại mô tả không chứa từ khóa cấm.');
    }

    public function test_company_can_edit_hidden_or_rejected_job_to_resubmit_for_review(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('resubmit_hidden@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $hiddenId   = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Will Hide']))->json('data.id');
        $rejectedId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, ['title' => 'Will Reject']))->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$hiddenId}/review", ['decision' => 'approve'])->assertStatus(200);
        $this->patchJson("/api/v1/admin/jobs/{$hiddenId}/hide", ['reason' => 'Tạm ẩn vi phạm'])->assertStatus(200);

        $this->patchJson("/api/v1/admin/jobs/{$rejectedId}/review", [
            'decision' => 'reject',
            'reason'   => 'Thiếu yêu cầu kỹ thuật',
        ])->assertStatus(200);

        // Doanh nghiệp sửa tin hidden -> tự động quay về pending / not_public, xóa hidden_reason
        Sanctum::actingAs($companyUser);
        $this->patchJson("/api/v1/company/jobs/{$hiddenId}", $this->validJobPayload($cat, [
            'title' => 'Fixed Hidden Job',
        ]))->assertStatus(200)
           ->assertJsonPath('data.review_status', 'pending')
           ->assertJsonPath('data.publication_status', 'not_public')
           ->assertJsonPath('data.hidden_reason', null);

        // Doanh nghiệp sửa tin rejected -> tự động quay về pending / not_public, xóa rejection_reason
        $this->patchJson("/api/v1/company/jobs/{$rejectedId}", $this->validJobPayload($cat, [
            'title' => 'Fixed Rejected Job',
        ]))->assertStatus(200)
           ->assertJsonPath('data.review_status', 'pending')
           ->assertJsonPath('data.publication_status', 'not_public')
           ->assertJsonPath('data.rejection_reason', null);
    }

    public function test_expired_job_lazy_sync_and_company_resubmit(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('expire_job@company.com', 'verified');
        $admin = $this->createAdmin();

        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $this->validJobPayload($cat, [
            'title'      => 'Expiring Job',
            'expires_at' => now()->addDays(3)->toIso8601String(),
        ]))->assertStatus(201)->json('data.id');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", ['decision' => 'approve'])->assertStatus(200);

        // Simulate expires_at passing
        \App\Models\Job::where('id', $jobId)->update(['expires_at' => now()->subHour()]);

        // Lazy sync when company lists jobs
        Sanctum::actingAs($companyUser);
        $this->getJson('/api/v1/company/jobs')
            ->assertStatus(200);

        $this->assertDatabaseHas('jobs', [
            'id'                 => $jobId,
            'publication_status' => 'expired',
            'review_status'      => 'approved',
        ]);

        $this->assertSame(
            1,
            \App\Models\Notification::where('user_id', $companyUser->id)
                ->where('event_type', 'job.expired')
                ->where('related_id', $jobId)
                ->count()
        );

        // Idempotent: Artisan sync does not duplicate notification
        $this->artisan('app:sync-expirations')->assertExitCode(0);
        $this->assertSame(
            1,
            \App\Models\Notification::where('user_id', $companyUser->id)
                ->where('event_type', 'job.expired')
                ->where('related_id', $jobId)
                ->count()
        );

        // Company renews expires_at -> resets to pending/not_public for admin re-approval
        $this->patchJson("/api/v1/company/jobs/{$jobId}", $this->validJobPayload($cat, [
            'title'      => 'Expiring Job Renewed',
            'expires_at' => now()->addDays(14)->toIso8601String(),
        ]))->assertStatus(200)
           ->assertJsonPath('data.review_status', 'pending')
           ->assertJsonPath('data.publication_status', 'not_public');
    }

    public function test_rejected_job_can_be_resubmitted_by_company_and_approved_by_admin(): void
    {
        $cat = $this->seedCatalogFixtures();
        [$companyUser] = $this->createCompanyActor('resubmit_e2e@company.com', 'verified');
        $admin = $this->createAdmin();

        $payload = $this->validJobPayload($cat, [
            'title'      => 'Backend Laravel Developer',
            'expires_at' => now()->addDays(14)->toIso8601String(),
        ]);

        // Step 1: Company creates job
        Sanctum::actingAs($companyUser);
        $jobId = $this->postJson('/api/v1/company/jobs', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.review_status', 'pending')
            ->assertJsonPath('data.publication_status', 'not_public')
            ->json('data.id');

        // Step 2: Admin rejects job
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", [
            'decision' => 'reject',
            'reason'   => 'Thiếu mô tả quyền lợi',
        ])->assertStatus(200)
          ->assertJsonPath('data.review_status', 'rejected')
          ->assertJsonPath('data.publication_status', 'not_public');

        // Step 3: Company resubmits (even without changing fields)
        Sanctum::actingAs($companyUser);
        $this->patchJson("/api/v1/company/jobs/{$jobId}", $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.review_status', 'pending')
            ->assertJsonPath('data.publication_status', 'not_public')
            ->assertJsonPath('data.rejection_reason', null);

        $this->assertDatabaseHas('jobs', [
            'id'                       => $jobId,
            'review_status'            => 'pending',
            'publication_status'       => 'not_public',
            'rejection_reason'         => null,
            'pending_revision_payload' => null,
        ]);

        // Step 4: Admin sees job in pending list and detail with company.verification_status = verified
        Sanctum::actingAs($admin);
        $pendingItems = $this->getJson('/api/v1/admin/jobs/pending')
            ->assertStatus(200)
            ->json('data.items');

        $this->assertTrue(collect($pendingItems)->contains(fn ($item) => (int) $item['id'] === (int) $jobId));

        $this->getJson("/api/v1/admin/jobs/{$jobId}")
            ->assertStatus(200)
            ->assertJsonPath('data.review_status', 'pending')
            ->assertJsonPath('data.company.verification_status', 'verified');

        // Step 5: Admin approves and job appears on public /api/v1/jobs
        $this->patchJson("/api/v1/admin/jobs/{$jobId}/review", [
            'decision' => 'approve',
        ])->assertStatus(200)
          ->assertJsonPath('data.review_status', 'approved')
          ->assertJsonPath('data.publication_status', 'active');

        $publicItems = $this->getJson('/api/v1/jobs')
            ->assertStatus(200)
            ->json('data.items');

        $this->assertTrue(collect($publicItems)->contains(fn ($item) => (int) $item['id'] === (int) $jobId));
    }
}
