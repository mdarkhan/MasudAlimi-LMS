<?php

namespace App\Http\Requests;

use App\Services\Zakat\ZakatCalculatorService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates Zakat calculator input. Values are optional (blank = 0) and must be
 * non-negative numbers. Nothing here is persisted — the request exists only to feed the
 * calculation.
 */
class ZakatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:999999999999'];

        $rules = [
            // The visitor's Nisab case (one of the ustaz's four); blank = the case matching the entered assets.
            'basis' => ['nullable', Rule::in(ZakatCalculatorService::NISAB_OPTIONS)],
            // The visitor's own per-gram selling price per metal — used only when the site has no price for it; never stored.
            'custom_gold_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'custom_silver_rate' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
        foreach ([...ZakatCalculatorService::assetKeys(), ...ZakatCalculatorService::LIABILITY_KEYS] as $key) {
            $rules[$key] = $money;
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function assets(): array
    {
        return $this->only(ZakatCalculatorService::assetKeys());
    }

    /** @return array<string, mixed> */
    public function liabilities(): array
    {
        return $this->only(ZakatCalculatorService::LIABILITY_KEYS);
    }

    /** @return array{gold: mixed, silver: mixed} */
    public function customRates(): array
    {
        return ['gold' => $this->input('custom_gold_rate'), 'silver' => $this->input('custom_silver_rate')];
    }
}
