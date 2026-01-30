<?php

namespace App\Http\Requests\Admin\Message;

use App\Http\Requests\BaseFormRequest;

class MessageRequest extends BaseFormRequest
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
            'title' => 'required_without:title_ar|string|unique:messages,title',
            'title_ar' => 'required_without:title|string|unique:messages,title_ar',
            'body' => 'required_without:body_ar|string',
            'body_ar' => 'required_without:body|string',
            ];
    }
}
