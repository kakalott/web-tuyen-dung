<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmCVExtractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->role === 'candidate';
    }

    public function rules(): array
    {
        return [
            'skills'   => ['present', 'array', 'max:50'],
            'skills.*' => ['required', 'string', 'min:1', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'skills.array' => 'Danh sách kỹ năng không hợp lệ.',
            'skills.max'   => 'Chỉ được nhập tối đa 50 kỹ năng cho mỗi CV.',
            'skills.*.max' => 'Mỗi tên kỹ năng không được vượt quá 80 ký tự.',
        ];
    }
}
