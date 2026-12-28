<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** What a staff member signs in with (users.email): a real address, or a login name — with a letter, so it is never a student's roll. */
class StaffLogin implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = str_contains((string) $value, '@')
            ? filter_var($value, FILTER_VALIDATE_EMAIL) !== false
            : preg_match('/^(?=.*[A-Za-z])[A-Za-z0-9._-]{3,50}$/', (string) $value) === 1;

        if (! $ok) {
            $fail(__('staff.login_invalid'));
        }
    }
}
