<?php

namespace App\Http\Requests\Admin;

use App\Enums\Capability;
use App\Models\Promotion;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Capability::EDIT_MENU_PRICES->value) ?? false;
    }

    /** Guests type codes in any case; PromotionValidator looks them up in capitals. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtoupper(trim($this->input('code')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        $promotion = $this->route('promotion');
        $promotion = $promotion instanceof Promotion ? $promotion : null;
        $uses = $promotion->uses ?? 0;

        return [
            'code' => [
                'required', 'string', 'between:3,30', 'regex:/^[A-Z0-9][A-Z0-9\-]*$/',
                Rule::unique('promotions', 'code')
                    ->where('restaurant_id', $user->restaurant_id)
                    ->ignore($promotion?->id),
                // Orders name the code they used, and an unfinished card
                // payment gives its use back by that name.
                ...($uses > 0 ? [Rule::in([$promotion->code ?? ''])] : []),
            ],
            'kind' => ['required', 'string', Rule::in(['percent', 'amount'])],
            'value' => [
                'required', 'numeric', 'decimal:0,2', 'gt:0',
                $this->input('kind') === 'percent' ? 'max:100' : 'max:99999.99',
            ],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i', ...($this->filled('starts_at') ? ['after:starts_at'] : [])],
            'max_uses' => ['nullable', 'integer', 'min:'.max(1, $uses), 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => __('messages.promo.code_taken'),
            'code.in' => __('messages.promo.code_locked'),
            'code.*' => __('messages.promo.code_format'),
            'value.max' => $this->input('kind') === 'percent'
                ? __('messages.promo.percent_max')
                : __('messages.promo.value_format'),
            'value.*' => __('messages.promo.value_format'),
            'ends_at.after' => __('messages.promo.ends_after_starts'),
            'max_uses.min' => __('messages.promo.max_uses_min'),
        ];
    }
}
