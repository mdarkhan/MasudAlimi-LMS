<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An issued course certificate. Written only by CertificateService. */
#[Fillable(['user_id', 'course_id', 'serial', 'code', 'student_name', 'student_name_en', 'course_title', 'issued_at', 'issued_by', 'revoked_at'])]
class Certificate extends Model
{
    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'revoked_at' => 'datetime', 'mailed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }

    /** The signed link in the congratulation mail: opens the certificate without a login (a revoked one is a 404). */
    public function mailUrl(): string
    {
        return \Illuminate\Support\Facades\URL::signedRoute('certificates.open', ['code' => $this->code]);
    }

    public function verifyUrl(): string
    {
        return route('certificates.verify', $this->code);
    }
}
