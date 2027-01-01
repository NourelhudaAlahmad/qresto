<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('refund-payments') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_minor' => ['required', 'integer', 'min:1'],
            // What the screen showed as refunded already (RefundPayment).
            'refunded_minor' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount_minor.*' => __('messages.refund.positive'),
            'reason.*' => __('messages.refund.reason'),
        ];
    }
}
