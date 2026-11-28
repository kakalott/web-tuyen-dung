<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerifyCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'action'              => ['nullable', 'string', Rule::in(['approve', 'reject', 'request_supplement'])],
            'verification_status' => ['required_without:action', 'nullable', 'string', Rule::in(['verified', 'unverified'])],
            'note'                => [
                'nullable',
                'string',
                'max:2000',
            ],
            'hide_active_jobs'    => ['nullable', 'boolean'],
            'restore_hidden_jobs' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $action = $this->input('action');
            $status = $this->input('verification_status');
            $note = trim((string) $this->input('note', ''));

            $requiresNote = in_array($action, ['reject', 'request_supplement'], true)
                || ($action === null && $status === 'unverified');

            if ($requiresNote && $note === '') {
                $validator->errors()->add('note', 'Vui lòng nhập ghi chú lý do khi từ chối, yêu cầu bổ sung hoặc thu hồi xác minh.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'verification_status.required' => 'Trạng thái xác minh là bắt buộc.',
            'verification_status.in'       => 'Trạng thái xác minh chỉ chấp nhận verified hoặc unverified.',
            'note.required_if'             => 'Vui lòng nhập ghi chú lý do khi từ chối hoặc hủy xác minh doanh nghiệp.',
        ];
    }
}
