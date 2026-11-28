<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyVerificationDocument;
use App\Models\CompanyVerificationHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CompanyService
{
    public function __construct(private NotificationService $notificationService)
    {
    }

    /**
     * COM-001 (API-COM-01): Xem hồ sơ doanh nghiệp, tài liệu pháp lý và lịch sử xác minh.
     */
    public function show(User $actor): Company
    {
        $company = Company::with([
            'verificationDocuments' => fn ($q) => $q->orderByDesc('id'),
            'verificationHistories' => fn ($q) => $q->with('actor:id,name')->orderByDesc('created_at')->orderByDesc('id'),
        ])->where('user_id', $actor->id)->first();

        if (!$company) {
            throw new ModelNotFoundException('Không tìm thấy hồ sơ doanh nghiệp.');
        }

        return $company;
    }

    /**
     * COM-001 (API-COM-02): Cập nhật thông tin hồ sơ doanh nghiệp phục vụ xác minh.
     */
    public function update(User $actor, array $dto): Company
    {
        return DB::transaction(function () use ($actor, $dto) {
            $company = Company::where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();

            if (!$company) {
                throw new ModelNotFoundException('Không tìm thấy hồ sơ doanh nghiệp.');
            }

            $company->company_name = trim($dto['company_name']);

            foreach (['description', 'website_url', 'tax_code', 'legal_representative', 'address'] as $field) {
                if (array_key_exists($field, $dto)) {
                    $company->{$field} = $dto[$field] !== null && trim((string) $dto[$field]) !== ''
                        ? trim((string) $dto[$field])
                        : null;
                }
            }

            $company->save();

            return $company->fresh([
                'verificationDocuments' => fn ($q) => $q->orderByDesc('id'),
                'verificationHistories' => fn ($q) => $q->with('actor:id,name')->orderByDesc('created_at')->orderByDesc('id'),
            ]);
        });
    }

    public function uploadVerificationDocument(User $actor, UploadedFile $file, string $documentType): CompanyVerificationDocument
    {
        $company = Company::where('user_id', $actor->id)->firstOrFail();

        if ($company->verification_request_status === 'approved' && $company->verification_status === 'verified') {
            throw new HttpException(409, 'STATE_CONFLICT: Doanh nghiệp đã được xác minh, không thể thay đổi giấy tờ pháp lý.');
        }

        $currentCount = CompanyVerificationDocument::where('company_id', $company->id)->count();
        if ($currentCount >= 5) {
            throw ValidationException::withMessages([
                'file' => ['Mỗi doanh nghiệp chỉ được đính kèm tối đa 5 tài liệu pháp lý.'],
            ]);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $storageKey = (string) Str::uuid() . '.' . $ext;
        $file->storeAs('', $storageKey, 'private_company_docs');

        return CompanyVerificationDocument::create([
            'company_id'        => $company->id,
            'document_type'     => $documentType,
            'original_filename' => $file->getClientOriginalName(),
            'storage_key'       => $storageKey,
            'mime_type'         => $file->getMimeType() ?: 'application/octet-stream',
            'file_size'         => (int) $file->getSize(),
            'uploaded_by'       => $actor->id,
        ]);
    }

    public function deleteVerificationDocument(User $actor, int $docId): void
    {
        $company = Company::where('user_id', $actor->id)->firstOrFail();

        if ($company->verification_request_status === 'approved' && $company->verification_status === 'verified') {
            throw new HttpException(409, 'STATE_CONFLICT: Doanh nghiệp đã được xác minh, không thể xóa giấy tờ pháp lý.');
        }

        $doc = CompanyVerificationDocument::where('id', $docId)
            ->where('company_id', $company->id)
            ->firstOrFail();

        Storage::disk('private_company_docs')->delete($doc->storage_key);
        $doc->delete();
    }

    public function streamOwnDocument(User $actor, int $docId): StreamedResponse
    {
        $company = Company::where('user_id', $actor->id)->firstOrFail();
        $doc = CompanyVerificationDocument::where('id', $docId)
            ->where('company_id', $company->id)
            ->firstOrFail();

        if (!Storage::disk('private_company_docs')->exists($doc->storage_key)) {
            throw new ModelNotFoundException('Không tìm thấy tệp tài liệu.');
        }

        return Storage::disk('private_company_docs')->response($doc->storage_key, $doc->original_filename, [
            'Content-Type'  => $doc->mime_type,
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function submitVerification(User $actor, array $dto = []): Company
    {
        return DB::transaction(function () use ($actor, $dto) {
            $company = Company::where('user_id', $actor->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($company->verification_request_status === 'approved' && $company->verification_status === 'verified') {
                throw new HttpException(409, 'STATE_CONFLICT: Doanh nghiệp đã được xác minh.');
            }

            foreach (['company_name', 'tax_code', 'legal_representative', 'address', 'website_url', 'description'] as $field) {
                if (array_key_exists($field, $dto) && $dto[$field] !== null) {
                    $trimmed = trim((string) $dto[$field]);
                    if ($trimmed !== '') {
                        $company->{$field} = $trimmed;
                    }
                }
            }

            $errors = [];
            if (trim((string) $company->company_name) === '') {
                $errors['company_name'] = ['Tên doanh nghiệp là bắt buộc.'];
            }
            if (trim((string) $company->tax_code) === '') {
                $errors['tax_code'] = ['Mã số thuế là bắt buộc để gửi xác minh.'];
            }
            if (trim((string) $company->legal_representative) === '') {
                $errors['legal_representative'] = ['Người đại diện pháp luật là bắt buộc.'];
            }
            if (trim((string) $company->address) === '') {
                $errors['address'] = ['Địa chỉ trụ sở là bắt buộc.'];
            }

            $docCount = CompanyVerificationDocument::where('company_id', $company->id)->count();
            if ($docCount < 1) {
                $errors['documents'] = ['Vui lòng tải lên ít nhất 1 giấy tờ pháp lý trước khi gửi xác minh.'];
            }

            if (!empty($errors)) {
                throw ValidationException::withMessages($errors);
            }

            $fromStatus = $company->verification_request_status ?: 'not_submitted';
            $action = ($fromStatus === 'not_submitted') ? 'submitted' : 'resubmitted';

            $company->verification_request_status = 'pending';
            $company->verification_submitted_at   = now();
            $company->save();

            CompanyVerificationHistory::create([
                'company_id'  => $company->id,
                'actor_id'    => $actor->id,
                'action'      => $action,
                'from_status' => $fromStatus,
                'to_status'   => 'pending',
                'note'        => $dto['note'] ?? null,
                'created_at'  => now(),
            ]);

            $this->notificationService->notifyAdmins('company.verification_submitted', [
                'content'      => "Doanh nghiệp \"{$company->company_name}\" đã gửi hồ sơ pháp lý chờ xác minh.",
                'related_type' => 'company',
                'related_id'   => $company->id,
            ]);

            return $company->fresh([
                'verificationDocuments' => fn ($q) => $q->orderByDesc('id'),
                'verificationHistories' => fn ($q) => $q->with('actor:id,name')->orderByDesc('created_at')->orderByDesc('id'),
            ]);
        });
    }
}
