<?php

namespace App\Http\Requests;

use App\Services\Auth\StudentRegistrationService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Self sign-up details. Shared by the email form and the "complete your profile" step after Google
 * (which has no email or password field — Google already proved the address).
 */
class StudentSignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $bengali = function (string $attribute, mixed $value, Closure $fail) {
            if (! preg_match('/\p{Bengali}/u', (string) $value)) {
                $fail(__('signup.needs_bengali'));
            }
        };
        $english = 'regex:/^[A-Za-z][A-Za-z .\'\-]*$/';

        $rules = [
            'name' => ['required', 'string', 'max:150', $bengali],
            'name_en' => ['required', 'string', 'max:150', $english],
            'guardian_name' => ['required', 'string', 'max:150', $bengali],
            'guardian_name_en' => ['required', 'string', 'max:150', $english],
            'gender' => ['required', \Illuminate\Validation\Rule::in(\App\Models\User::GENDERS)],
            'phone' => ['required', 'string', 'max:30', function (string $attribute, mixed $value, Closure $fail) {
                $digits = ltrim(StudentRegistrationService::cleanPhone((string) $value), '+');
                if (strlen($digits) < 10 || strlen($digits) > 15) {
                    $fail(__('signup.bad_phone'));
                }
            }],
            'website' => ['nullable', 'max:0'],   // honeypot: people never see it, bots fill it
        ];

        if (! $this->routeIs('register.google.*')) {
            $rules['email'] = ['required', 'string', 'email:rfc', 'max:190'];
            $rules['password'] = ['required', 'string', 'confirmed', Password::min(6)];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name_en.regex' => __('signup.needs_english'),
            'guardian_name_en.regex' => __('signup.needs_english'),
            'website.max' => __('signup.bot'),
            'gender.required' => __('signup.gender_required'),
            'gender.in' => __('signup.gender_required'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => __('signup.name_bn'),
            'name_en' => __('signup.name_en'),
            'guardian_name' => __('signup.guardian_bn'),
            'guardian_name_en' => __('signup.guardian_en'),
            'phone' => __('signup.phone'),
            'gender' => __('signup.gender'),
            'email' => __('signup.email'),
            'password' => __('auth.password'),
        ];
    }
}
