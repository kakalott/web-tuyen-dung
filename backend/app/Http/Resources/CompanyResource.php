<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'user_id'             => $this->user_id,
            'company_name'                => $this->company_name,
            'description'                 => $this->description,
            'website_url'                 => $this->website_url,
            'tax_code'                    => $this->tax_code,
            'legal_representative'        => $this->legal_representative,
            'address'                     => $this->address,
            'verification_status'         => $this->verification_status,
            'verification_request_status' => $this->verification_request_status ?? 'not_submitted',
            'verification_submitted_at'   => $this->verification_submitted_at?->toIso8601String(),
            'verification_note'           => $this->verification_note,
            'verified_by'         => $this->verified_by,
            'verified_at'         => $this->verified_at?->toIso8601String(),
            'created_at'          => $this->created_at?->toIso8601String(),
            'updated_at'          => $this->updated_at?->toIso8601String(),

            'user' => $this->whenLoaded('user', fn () => [
                'id'             => $this->user->id,
                'name'           => $this->user->name,
                'email'          => $this->user->email,
                'account_status' => $this->user->account_status ?? null,
            ]),

            'verifier' => $this->whenLoaded('verifier', fn () => $this->verifier ? [
                'id'    => $this->verifier->id,
                'name'  => $this->verifier->name,
                'email' => $this->verifier->email,
            ] : null),

            // Risk & Activity Metrics (khi được nạp qua withCount)
            'jobs_total'           => $this->when(isset($this->jobs_total), fn () => (int) $this->jobs_total),
            'active_jobs_count'    => $this->when(isset($this->active_jobs_count), fn () => (int) $this->active_jobs_count),
            'hidden_jobs_count'    => $this->when(isset($this->hidden_jobs_count), fn () => (int) $this->hidden_jobs_count),
            'rejected_jobs_count'  => $this->when(isset($this->rejected_jobs_count), fn () => (int) $this->rejected_jobs_count),
            'pending_jobs_count'          => $this->when(isset($this->pending_jobs_count), fn () => (int) $this->pending_jobs_count),
            'revoked_hidden_jobs_count'   => (int) ($this->revoked_hidden_jobs_count ?? 0),
            'recent_jobs'                 => $this->when(isset($this->recent_jobs), fn () => $this->recent_jobs),
            'hidden_jobs_affected'        => $this->when(isset($this->hidden_jobs_affected), fn () => (int) $this->hidden_jobs_affected),
            'restored_jobs_count'         => $this->when(isset($this->restored_jobs_count), fn () => (int) $this->restored_jobs_count),
            'affected_applications_count' => $this->when(isset($this->affected_applications_count), fn () => (int) $this->affected_applications_count),
            'documents_count'      => $this->when(isset($this->documents_count), fn () => (int) $this->documents_count),

            'documents' => $this->whenLoaded('verificationDocuments', fn () => $this->verificationDocuments->map(fn ($doc) => [
                'id'                => $doc->id,
                'document_type'     => $doc->document_type,
                'original_filename' => $doc->original_filename,
                'mime_type'         => $doc->mime_type,
                'file_size'         => (int) $doc->file_size,
                'created_at'        => $doc->created_at?->toIso8601String(),
            ])->values()),

            'verification_histories' => $this->whenLoaded('verificationHistories', fn () => $this->verificationHistories->map(fn ($h) => [
                'id'          => $h->id,
                'action'      => $h->action,
                'from_status' => $h->from_status,
                'to_status'   => $h->to_status,
                'note'        => $h->note,
                'actor_name'  => $h->relationLoaded('actor') ? $h->actor?->name : null,
                'created_at'  => $h->created_at?->toIso8601String(),
            ])->values()),
        ];
    }
}
