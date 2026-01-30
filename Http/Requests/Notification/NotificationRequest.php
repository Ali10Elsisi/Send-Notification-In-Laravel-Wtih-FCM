<?php

namespace App\Http\Requests\Admin\Notification;

use App\Http\Requests\BaseFormRequest;

class NotificationRequest extends BaseFormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'message_type' => 'required|in:static,dynamic',
            'title' => ['string', function ($attribute, $value, $fail) {
                if ($this->input('message_type') === 'dynamic') {
                    if (empty($value)) {
                        $fail('The ' . $attribute . ' field is required when message type is dynamic.');
                    }
                } else {
                    if (empty($value) && empty($this->input('title_ar'))) {
                        $fail('The ' . $attribute . ' field is required when title_ar is not present.');
                    }
                }
            }],
            'body' => ['string', function ($attribute, $value, $fail) {
                if ($this->input('message_type') === 'dynamic') {
                    if (empty($value)) {
                        $fail('The ' . $attribute . ' field is required when message type is dynamic.');
                    }
                } else {
                    if (empty($value) && empty($this->input('body_ar'))) {
                        $fail('The ' . $attribute . ' field is required when body_ar is not present.');
                    }
                }
            }],
            'title_ar' => ['string', function ($attribute, $value, $fail) {
                if ($this->input('message_type') !== 'dynamic') {
                    if (empty($value) && empty($this->input('title'))) {
                        $fail('The ' . $attribute . ' field is required when title is not present.');
                    }
                }
            }],
            'body_ar' => ['string', function ($attribute, $value, $fail) {
                if ($this->input('message_type') !== 'dynamic') {
                    if (empty($value) && empty($this->input('body'))) {
                        $fail('The ' . $attribute . ' field is required when body is not present.');
                    }
                }
            }],
            'is_read' => 'nullable|boolean',
            'admin_ids' => 'nullable|array',
            'admin_ids.*' => 'exists:admins,id',
        ];
    
    }
    
}
