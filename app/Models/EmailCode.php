<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/** A one-time 6-digit code sent by email. Only its hash is stored. Written only by EmailCodeService. */
#[Fillable(['purpose', 'email', 'user_id', 'code_hash', 'attempts', 'expires_at', 'consumed_at'])]
#[Hidden(['code_hash'])]
class EmailCode extends Model
{
    public const SIGNUP = 'signup';

    public const RESET = 'reset';

    /** A signed-in student adding or changing their email (owner 2026-12-08). */
    public const VERIFY = 'verify';

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
