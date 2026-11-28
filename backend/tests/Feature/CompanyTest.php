<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\CandidateCV;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\EmploymentType;
use App\Models\Job;
use App\Models\JobGroup;
use App\Models\SeniorityLevel;
use App\Models\User;
use App\Models\WorkMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    private function createCompanyUser(string $email = 'hr@example.invalid.test'): array
    {
        $user = User::factory()->create([
            'name'           => 'HR Manager',
            'email'          => $email,
            'role'           => 'company',
            'account_status' => 'active',
        ]);

        $company = Company::create([
            'user_id'             => $user->id,
            'company_name'        => 'Example Tech Corp',
            'description'         => 'Initial description',
            'website_url'         => 'https://example.invalid.test',
            'verification_status' => 'unverified',
        ]);

        return [$user, $company];
    }

    private function createAdminUser(): User
    {
        return User::factory()->create([
            'name'           => 'System Admin',
            'email'          => 'admin@example.invalid.test',
            'role'           => 'admin',
            'account_status' => 'active',
        ]);
    }

    /**
     * TC-COM-01: Doanh nghiệp xem và cập nhật thông tin hồ sơ công ty thành công.
     */
    public function test_company_can_view_and_update_own_profile(): void
    {
        [$companyUser, $company] = $this->createCompanyUser();
        Sanctum::actingAs($companyUser);

        // 1. Xem hồ sơ (API-COM-01)
        $getRes = $this->getJson('/api/v1/company/profile');
        $getRes->assertStatus(200)
            ->assertJsonPath('data.id', $company->id)
            ->assertJsonPath('data.company_name', 'Example Tech Corp')
            ->assertJsonPath('data.verification_status', 'unverified');

        // 2. Cập nhật hồ sơ (API-COM-02)
        $patchRes = $this->patchJson('/api/v1/company/profile', [
            'company_name' => 'Example AI Solutions JSC',
            'description'  => 'Updated company profile for verification',
            'website_url'  => 'https://ai.example.invalid.test',
        ]);

        $patchRes->assertStatus(200)
            ->assertJsonPath('data.company_name', 'Example AI Solutions JSC')
            ->assertJsonPath('data.description', 'Updated company profile for verification')
            ->assertJsonPath('data.website_url', 'https://ai.example.invalid.test')
            ->assertJsonPath('data.verification_status', 'unverified');

        $this->assertDatabaseHas('companies', [
            'id'                  => $company->id,
            'company_name'        => 'Example AI Solutions JSC',
            'verification_status' => 'unverified',
        ]);
    }

    /**
     * TC-COM-02: Chặn doanh nghiệp tự gán verification_status = verified qua API cập nhật hồ sơ.
     */
    public function test_company_cannot_self_verify_via_profile_update(): void
    {
        [$companyUser, $company] = $this->createCompanyUser();
        Sanctum::actingAs($companyUser);

        $response = $this->patchJson('/api/v1/company/profile', [
            'company_name'        => 'Sneaky Verified Corp',
            'description'         => 'Trying to bypass admin verification',
            'website_url'         => 'https://sneaky.example.invalid.test',
            'verification_status' => 'verified',
            'verified_by'         => $companyUser->id,
            'verified_at'         => now()->toIso8601String(),
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.company_name', 'Sneaky Verified Corp')
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.verified_by', null)
            ->assertJsonPath('data.verified_at', null);

        $this->assertDatabaseHas('companies', [
            'id'                  => $company->id,
            'verification_status' => 'unverified',
            'verified_by'         => null,
            'verified_at'         => null,
        ]);
    }

    /**
     * TC-COM-03: Luồng Admin xem danh sách chờ duyệt, xem chi tiết và xác minh / từ chối doanh nghiệp.
     */
    public function test_admin_can_list_inspect_and_verify_company(): void
    {
        [$companyUser, $company] = $this->createCompanyUser();
        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);

        // 1. Lấy danh sách doanh nghiệp chưa xác minh (API-ADM-01)
        $listRes = $this->getJson('/api/v1/admin/companies/unverified');
        $listRes->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $company->id)
            ->assertJsonPath('data.0.user.email', $companyUser->email);

        // 2. Xem chi tiết doanh nghiệp (API-ADM-02)
        $detailRes = $this->getJson("/api/v1/admin/companies/{$company->id}");
        $detailRes->assertStatus(200)
            ->assertJsonPath('data.id', $company->id)
            ->assertJsonPath('data.verification_status', 'unverified');

        // 3. Admin duyệt xác minh thành công (API-ADM-03 -> verified)
        $approveRes = $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'verified',
            'note'                => 'Đã đối chiếu thông tin website và hồ sơ doanh nghiệp hợp lệ.',
        ]);

        $approveRes->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.verified_by', $admin->id)
            ->assertJsonPath('data.verification_note', 'Đã đối chiếu thông tin website và hồ sơ doanh nghiệp hợp lệ.');

        $company->refresh();
        $this->assertEquals('verified', $company->verification_status);
        $this->assertEquals($admin->id, $company->verified_by);
        $this->assertNotNull($company->verified_at);

        // 4. Danh sách chờ xác minh lúc này phải rỗng
        $this->getJson('/api/v1/admin/companies/unverified')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 0);

        // 5. Từ chối / hủy xác minh bắt buộc phải có note (422)
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'unverified',
            'note'                => '',
        ])->assertStatus(422);

        // 6. Hủy xác minh kèm lý do hợp lệ -> verified_at quay về null
        $revokeRes = $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'unverified',
            'note'                => 'Website doanh nghiệp không phản hồi, yêu cầu cập nhật lại.',
        ]);

        $revokeRes->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.verified_by', $admin->id)
            ->assertJsonPath('data.verified_at', null);
    }

    /**
     * TC-COM-04: Chặn truy cập sai vai trò (RBAC) vào API của Company và Admin.
     */
    public function test_role_guards_block_unauthorized_access(): void
    {
        [$companyUser, $company] = $this->createCompanyUser();
        $candidate = User::factory()->create([
            'role'           => 'candidate',
            'account_status' => 'active',
        ]);

        // Candidate gọi API Company -> 403
        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/company/profile')->assertStatus(403);
        $this->getJson('/api/v1/admin/companies/unverified')->assertStatus(403);

        // Company gọi API Admin xác minh chính mình -> 403
        Sanctum::actingAs($companyUser);
        $this->getJson('/api/v1/admin/companies/unverified')->assertStatus(403);
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'verified',
        ])->assertStatus(403);
    }

    private function seedLookupsForCompanyJobs(): array
    {
        $jg = JobGroup::firstOrCreate(['name' => 'IT'], ['is_active' => true]);
        $et = EmploymentType::firstOrCreate(['name' => 'Full-time'], ['is_active' => true]);
        $wm = WorkMode::firstOrCreate(['name' => 'Hybrid'], ['is_active' => true]);
        $sl = SeniorityLevel::firstOrCreate(['name' => 'Junior'], ['is_active' => true]);

        return compact('jg', 'et', 'wm', 'sl');
    }

    private function createJobForCompany(Company $company, array $lookups, string $reviewStatus, string $pubStatus, string $title = 'Backend Engineer'): Job
    {
        $job = new Job();
        $job->company_id         = $company->id;
        $job->job_group_id       = $lookups['jg']->id;
        $job->employment_type_id = $lookups['et']->id;
        $job->work_mode_id       = $lookups['wm']->id;
        $job->seniority_level_id = $lookups['sl']->id;
        $job->title              = $title;
        $job->description        = 'Mô tả công việc đầy đủ.';
        $job->requirements_text  = 'Yêu cầu ứng viên đầy đủ.';
        $job->review_status      = $reviewStatus;
        $job->publication_status = $pubStatus;
        $job->expires_at         = now()->addDays(15);
        $job->save();

        return $job;
    }

    public function test_admin_can_list_companies_by_tabs_with_job_violation_metrics(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [, $unverified] = $this->createCompanyUser('unverified_comp@invalid.test');
        [$verUser, $verified] = $this->createCompanyUser('verified_comp@invalid.test');
        $verified->verification_status = 'verified';
        $verified->verified_at = now();
        $verified->save();

        // 1 active, 2 hidden, 1 rejected
        $this->createJobForCompany($verified, $lookups, 'approved', 'active', 'Active Job');
        $this->createJobForCompany($verified, $lookups, 'approved', 'hidden', 'Hidden Job 1');
        $this->createJobForCompany($verified, $lookups, 'approved', 'hidden', 'Hidden Job 2');
        $this->createJobForCompany($verified, $lookups, 'rejected', 'not_public', 'Rejected Job');

        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);

        $res = $this->getJson('/api/v1/admin/companies?verification_status=verified');
        $res->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $verified->id)
            ->assertJsonPath('data.items.0.jobs_total', 4)
            ->assertJsonPath('data.items.0.active_jobs_count', 1)
            ->assertJsonPath('data.items.0.hidden_jobs_count', 2)
            ->assertJsonPath('data.items.0.rejected_jobs_count', 1)
            ->assertJsonPath('data.summary.unverified_total', 1)
            ->assertJsonPath('data.summary.verified_total', 1);
    }

    public function test_admin_revoke_verification_hides_active_jobs_and_notifies_company(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [$compUser, $company] = $this->createCompanyUser('revoke_comp@invalid.test');
        $company->verification_status = 'verified';
        $company->verified_at = now();
        $company->save();

        $activeJob = $this->createJobForCompany($company, $lookups, 'approved', 'active', 'Active Job');
        $closedJob = $this->createJobForCompany($company, $lookups, 'approved', 'closed', 'Closed Job');

        // Tạo application cũ gắn với activeJob
        $candUser = User::factory()->create(['role' => 'candidate', 'account_status' => 'active']);
        $candProfile = CandidateProfile::create(['user_id' => $candUser->id]);
        $cv = new CandidateCV();
        $cv->candidate_profile_id = $candProfile->id;
        $cv->original_filename    = 'cand.pdf';
        $cv->storage_key          = 'cand-uuid.pdf';
        $cv->mime_type            = 'application/pdf';
        $cv->file_size            = 1024;
        $cv->sha256               = hash('sha256', 'cand');
        $cv->parse_status         = 'processed';
        $cv->uploaded_at          = now();
        $cv->save();

        $app = new Application();
        $app->job_id               = $activeJob->id;
        $app->candidate_profile_id = $candProfile->id;
        $app->cv_id                = $cv->id;
        $app->status               = 'pending';
        $app->applied_at           = now();
        $app->save();

        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);

        $res = $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'unverified',
            'note'                => 'Đăng nhiều tin vi phạm',
            'hide_active_jobs'    => true,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.verified_at', null)
            ->assertJsonPath('data.hidden_jobs_affected', 1);

        $this->assertEquals('hidden', $activeJob->fresh()->publication_status);
        $this->assertEquals('closed', $closedJob->fresh()->publication_status);
        $this->assertDatabaseHas('applications', ['id' => $app->id]);
        $this->assertDatabaseHas('notifications', [
            'user_id'    => $compUser->id,
            'event_type' => 'company.verification_revoked',
            'related_id' => $company->id,
        ]);

        // Tin active cũ biến mất khỏi public API
        $this->getJson('/api/v1/jobs')->assertJsonCount(0, 'data.items');

        // Công ty bị chặn tạo tin mới -> 403
        Sanctum::actingAs($compUser);
        $this->postJson('/api/v1/company/jobs', [
            'title'              => 'Blocked New Job',
            'description'        => 'Desc',
            'requirements_text'  => 'Req',
            'job_group_id'       => $lookups['jg']->id,
            'employment_type_id' => $lookups['et']->id,
            'work_mode_id'       => $lookups['wm']->id,
            'seniority_level_id' => $lookups['sl']->id,
        ])->assertStatus(403);
    }

    public function test_admin_revoke_verification_without_hiding_active_jobs_when_flag_false(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [, $company] = $this->createCompanyUser('revoke_keep@invalid.test');
        $company->verification_status = 'verified';
        $company->verified_at = now();
        $company->save();

        $activeJob = $this->createJobForCompany($company, $lookups, 'approved', 'active', 'Kept Active Job');
        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);

        $res = $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'unverified',
            'note'                => 'Cần bổ sung giấy phép mới',
            'hide_active_jobs'    => false,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.hidden_jobs_affected', 0);

        $this->assertEquals('active', $activeJob->fresh()->publication_status);
    }

    public function test_admin_can_reverify_previously_revoked_company(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [$compUser, $company] = $this->createCompanyUser('reverify@invalid.test');
        $admin = $this->createAdminUser();

        $company->verification_status = 'unverified';
        $company->verified_by = $admin->id;
        $company->verification_note = 'Đã thu hồi trước đó';
        $company->save();

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'verified',
            'note'                => 'Đã bổ sung hồ sơ hợp lệ',
        ])->assertStatus(200)
          ->assertJsonPath('data.verification_status', 'verified');

        $this->assertDatabaseHas('notifications', [
            'user_id'    => $compUser->id,
            'event_type' => 'company.verified',
            'related_id' => $company->id,
        ]);

        // Công ty được phép tạo tin mới trở lại
        Sanctum::actingAs($compUser);
        $this->postJson('/api/v1/company/jobs', [
            'title'              => 'Allowed New Job',
            'description'        => 'Desc',
            'requirements_text'  => 'Req',
            'job_group_id'       => $lookups['jg']->id,
            'employment_type_id' => $lookups['et']->id,
            'work_mode_id'       => $lookups['wm']->id,
            'seniority_level_id' => $lookups['sl']->id,
        ])->assertStatus(201);
    }

    public function test_revoke_verification_notifies_company_and_candidates_with_active_applications_only(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [$compUser, $company] = $this->createCompanyUser('notify_revoke@invalid.test');
        $company->verification_status = 'verified';
        $company->verified_at = now();
        $company->save();

        $activeJob = $this->createJobForCompany($company, $lookups, 'approved', 'active', 'Senior Java');

        // Ứng viên A: đơn pending
        $candA = User::factory()->create(['role' => 'candidate', 'account_status' => 'active']);
        $profA = CandidateProfile::create(['user_id' => $candA->id]);
        $cvA = new CandidateCV();
        $cvA->candidate_profile_id = $profA->id;
        $cvA->original_filename = 'a.pdf';
        $cvA->storage_key = 'a-uuid.pdf';
        $cvA->mime_type = 'application/pdf';
        $cvA->file_size = 512;
        $cvA->sha256 = hash('sha256', 'a');
        $cvA->parse_status = 'processed';
        $cvA->uploaded_at = now();
        $cvA->save();

        $appA = new Application();
        $appA->job_id = $activeJob->id;
        $appA->candidate_profile_id = $profA->id;
        $appA->cv_id = $cvA->id;
        $appA->status = 'pending';
        $appA->applied_at = now();
        $appA->save();

        // Ứng viên B: đơn đã rejected (terminal)
        $candB = User::factory()->create(['role' => 'candidate', 'account_status' => 'active']);
        $profB = CandidateProfile::create(['user_id' => $candB->id]);
        $cvB = new CandidateCV();
        $cvB->candidate_profile_id = $profB->id;
        $cvB->original_filename = 'b.pdf';
        $cvB->storage_key = 'b-uuid.pdf';
        $cvB->mime_type = 'application/pdf';
        $cvB->file_size = 512;
        $cvB->sha256 = hash('sha256', 'b');
        $cvB->parse_status = 'processed';
        $cvB->uploaded_at = now();
        $cvB->save();

        $appB = new Application();
        $appB->job_id = $activeJob->id;
        $appB->candidate_profile_id = $profB->id;
        $appB->cv_id = $cvB->id;
        $appB->status = 'rejected';
        $appB->applied_at = now();
        $appB->save();

        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);

        $res = $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'unverified',
            'note'                => 'Vi phạm quy định nội bộ ABC',
            'hide_active_jobs'    => true,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'unverified')
            ->assertJsonPath('data.affected_applications_count', 1);

        // 1. Tin chuyển hidden
        $this->assertEquals('hidden', $activeJob->fresh()->publication_status);

        // 2. Doanh nghiệp nhận notification chứa lý do nội bộ
        $compNotif = \App\Models\Notification::where('user_id', $compUser->id)
            ->where('event_type', 'company.verification_revoked')
            ->first();
        $this->assertNotNull($compNotif);
        $this->assertStringContainsString('Vi phạm quy định nội bộ ABC', $compNotif->content);

        // 3. Ứng viên A nhận notification trung lập, KHÔNG chứa lý do nội bộ, đơn vẫn pending
        $candANotif = \App\Models\Notification::where('user_id', $candA->id)
            ->where('event_type', 'application.company_revoked')
            ->first();
        $this->assertNotNull($candANotif);
        $this->assertStringNotContainsString('Vi phạm quy định nội bộ ABC', $candANotif->content);
        $this->assertEquals('pending', $appA->fresh()->status);

        // 4. Ứng viên B (rejected) KHÔNG nhận notification
        $this->assertDatabaseMissing('notifications', [
            'user_id'    => $candB->id,
            'event_type' => 'application.company_revoked',
        ]);
    }

    public function test_candidate_applications_api_returns_company_verification_and_job_publication_status(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [, $company] = $this->createCompanyUser('app_status@invalid.test');
        $company->verification_status = 'verified';
        $company->verified_at = now();
        $company->save();

        $activeJob = $this->createJobForCompany($company, $lookups, 'approved', 'active', 'Backend Go');

        $cand = User::factory()->create(['role' => 'candidate', 'account_status' => 'active']);
        $prof = CandidateProfile::create(['user_id' => $cand->id]);
        $cv = new CandidateCV();
        $cv->candidate_profile_id = $prof->id;
        $cv->original_filename = 'go.pdf';
        $cv->storage_key = 'go-uuid.pdf';
        $cv->mime_type = 'application/pdf';
        $cv->file_size = 512;
        $cv->sha256 = hash('sha256', 'go');
        $cv->parse_status = 'processed';
        $cv->uploaded_at = now();
        $cv->save();

        $app = new Application();
        $app->job_id = $activeJob->id;
        $app->candidate_profile_id = $prof->id;
        $app->cv_id = $cv->id;
        $app->status = 'pending';
        $app->applied_at = now();
        $app->save();

        // Admin thu hồi xác minh công ty
        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'verification_status' => 'unverified',
            'note'                => 'Thu hồi kiểm tra',
            'hide_active_jobs'    => true,
        ])->assertStatus(200);

        // Candidate gọi API-APP-02
        Sanctum::actingAs($cand);
        $this->getJson('/api/v1/candidate/applications')
            ->assertStatus(200)
            ->assertJsonPath('data.items.0.id', $app->id)
            ->assertJsonPath('data.items.0.company_verification_status', 'unverified')
            ->assertJsonPath('data.items.0.job_publication_status', 'hidden');
    }

    public function test_company_verification_documents_and_resubmit_workflow(): void
    {
        \Illuminate\Support\Facades\Storage::fake('private_company_docs');
        [$compUser, $company] = $this->createCompanyUser('docs_flow@invalid.test');
        [$otherCompUser] = $this->createCompanyUser('other_docs@invalid.test');
        $admin = $this->createAdminUser();

        // 1. Chưa có tài liệu & thiếu thông tin pháp lý -> submit bị 422
        Sanctum::actingAs($compUser);
        $this->postJson('/api/v1/company/verification/submit', [])
            ->assertStatus(422);

        // 2. Upload tài liệu PDF hợp lệ -> lưu vào private_company_docs, ẩn storage_key
        $pdf = \Illuminate\Http\UploadedFile::fake()->createWithContent('giay-phep.pdf', '%PDF-1.4 content');
        $uploadRes = $this->postJson('/api/v1/company/verification/documents', [
            'file'          => $pdf,
            'document_type' => 'business_license',
        ]);
        $uploadRes->assertStatus(201)->assertJsonMissing(['storage_key']);
        $docId = $uploadRes->json('data.id');

        $docRecord = \App\Models\CompanyVerificationDocument::findOrFail($docId);
        \Illuminate\Support\Facades\Storage::disk('private_company_docs')->assertExists($docRecord->storage_key);

        // 3. Company khác không thể xem hoặc xóa tài liệu -> 404
        Sanctum::actingAs($otherCompUser);
        $this->get("/api/v1/company/verification/documents/{$docId}/file")->assertStatus(404);
        $this->deleteJson("/api/v1/company/verification/documents/{$docId}")->assertStatus(404);

        // 4. Company gửi hồ sơ đầy đủ -> verification_request_status = pending + history + notify admin
        Sanctum::actingAs($compUser);
        $this->postJson('/api/v1/company/verification/submit', [
            'company_name'         => 'Alpha Legal Tech',
            'tax_code'             => '0312345678',
            'legal_representative' => 'Nguyễn Văn A',
            'address'              => '123 Nguyễn Huệ, Q1, TP.HCM',
        ])->assertStatus(200)
          ->assertJsonPath('data.verification_request_status', 'pending')
          ->assertJsonPath('data.verification_status', 'unverified');

        $this->assertDatabaseHas('company_verification_histories', [
            'company_id' => $company->id,
            'action'     => 'submitted',
            'to_status'  => 'pending',
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id'      => $admin->id,
            'event_type'   => 'company.verification_submitted',
            'related_type' => 'company',
            'related_id'   => $company->id,
        ]);

        // 5. Admin xem tài liệu & yêu cầu bổ sung (bắt buộc note)
        Sanctum::actingAs($admin);
        $this->get("/api/v1/admin/companies/{$company->id}/documents/{$docId}/file")->assertStatus(200);
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'action' => 'request_supplement',
            'note'   => '',
        ])->assertStatus(422);

        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'action' => 'request_supplement',
            'note'   => 'Thiếu bản scan mặt sau ĐKKD',
        ])->assertStatus(200)
          ->assertJsonPath('data.verification_request_status', 'needs_supplement')
          ->assertJsonPath('data.verification_status', 'unverified');

        // 6. Company gửi lại -> resubmitted -> Admin approve -> verified
        Sanctum::actingAs($compUser);
        $this->postJson('/api/v1/company/verification/submit', [])
            ->assertStatus(200)
            ->assertJsonPath('data.verification_request_status', 'pending');

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'action' => 'approve',
            'note'   => 'Hồ sơ hợp lệ',
        ])->assertStatus(200)
          ->assertJsonPath('data.verification_request_status', 'approved')
          ->assertJsonPath('data.verification_status', 'verified');

        // 7. Đã approved -> khóa upload/xóa tài liệu (409)
        Sanctum::actingAs($compUser);
        $this->deleteJson("/api/v1/company/verification/documents/{$docId}")->assertStatus(409);
    }

    public function test_reverify_company_auto_restores_only_valid_revoked_jobs(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [$compUser, $company] = $this->createCompanyUser('restore_jobs@invalid.test');
        $company->verification_status = 'verified';
        $company->verification_request_status = 'approved';
        $company->verified_at = now();
        $company->save();

        // Job A: approved, active, còn hạn -> sẽ bị ẩn khi thu hồi và được khôi phục khi duyệt lại
        $jobA = $this->createJobForCompany($company, $lookups, 'approved', 'active', 'Job A Valid');
        $jobA->expires_at = now()->addDays(10);
        $jobA->save();

        // Job B: approved, hidden do vi phạm nội dung -> KHÔNG được khôi phục
        $jobB = $this->createJobForCompany($company, $lookups, 'approved', 'hidden', 'Job B Violation');
        $jobB->hidden_reason = 'Vi phạm nội dung lừa đảo';
        $jobB->save();

        // Job C: approved, active lúc thu hồi, sau đó hết hạn -> KHÔNG được khôi phục
        $jobC = $this->createJobForCompany($company, $lookups, 'approved', 'active', 'Job C Expired');
        $jobC->expires_at = now()->addMinutes(5);
        $jobC->save();

        // Job D: approved, closed -> giữ nguyên closed
        $jobD = $this->createJobForCompany($company, $lookups, 'approved', 'closed', 'Job D Closed');

        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);

        // Bước 1: Thu hồi xác minh (hide_active_jobs = true)
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'action'           => 'reject',
            'note'             => 'Cần kiểm tra giấy phép',
            'hide_active_jobs' => true,
        ])->assertStatus(200);

        $this->assertEquals('hidden', $jobA->fresh()->publication_status);
        $this->assertStringStartsWith(\App\Services\AdminService::REVOKED_HIDDEN_PREFIX, $jobA->fresh()->hidden_reason);

        // Bước 2: Mô phỏng Job C hết hạn trước khi duyệt lại
        $jobC->expires_at = now()->subDay();
        $jobC->save();

        // Kiểm tra revoked_hidden_jobs_count chỉ đếm Job A (1 tin)
        $this->getJson("/api/v1/admin/companies/{$company->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.revoked_hidden_jobs_count', 1);

        // Bước 3: Admin phê duyệt lại (restore_hidden_jobs = true)
        $reverifyRes = $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'action'              => 'approve',
            'note'                => 'Đã bổ sung giấy phép hợp lệ',
            'restore_hidden_jobs' => true,
        ]);

        $reverifyRes->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.restored_jobs_count', 1);

        // Job A trở lại active và xuất hiện ở GET /api/v1/jobs
        $this->assertEquals('active', $jobA->fresh()->publication_status);
        $this->assertNull($jobA->fresh()->hidden_reason);
        $this->getJson('/api/v1/jobs')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $jobA->id);

        // Job B, Job C vẫn hidden; Job D vẫn closed
        $this->assertEquals('hidden', $jobB->fresh()->publication_status);
        $this->assertEquals('Vi phạm nội dung lừa đảo', $jobB->fresh()->hidden_reason);
        $this->assertEquals('hidden', $jobC->fresh()->publication_status);
        $this->assertEquals('closed', $jobD->fresh()->publication_status);

        // Notification company.verified có đề cập tự động hiển thị lại 1 tin
        $notif = \App\Models\Notification::where('user_id', $compUser->id)
            ->where('event_type', 'company.verified')
            ->latest('id')
            ->first();
        $this->assertNotNull($notif);
        $this->assertStringContainsString('1 tin tuyển dụng còn hiệu lực', $notif->content);
    }

    public function test_reverify_company_does_not_restore_jobs_when_flag_is_false(): void
    {
        $lookups = $this->seedLookupsForCompanyJobs();
        [, $company] = $this->createCompanyUser('no_restore@invalid.test');
        $company->verification_status = 'verified';
        $company->verification_request_status = 'approved';
        $company->verified_at = now();
        $company->save();

        $jobA = $this->createJobForCompany($company, $lookups, 'approved', 'active', 'Job A Kept Hidden');
        $admin = $this->createAdminUser();
        Sanctum::actingAs($admin);

        // Thu hồi xác minh -> ẩn Job A
        $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'action'           => 'reject',
            'note'             => 'Tạm thu hồi',
            'hide_active_jobs' => true,
        ])->assertStatus(200);

        // Duyệt lại với restore_hidden_jobs = false -> Job A vẫn hidden
        $res = $this->patchJson("/api/v1/admin/companies/{$company->id}/verification", [
            'action'              => 'approve',
            'note'                => 'Duyệt lại nhưng chưa mở tin',
            'restore_hidden_jobs' => false,
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.restored_jobs_count', 0);

        $this->assertEquals('hidden', $jobA->fresh()->publication_status);
    }
}
