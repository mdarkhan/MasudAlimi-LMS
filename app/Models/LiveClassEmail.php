<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One reminder email of a live class to one student; minutes_before 0 = the "class has begun" one. */
#[Fillable(['live_class_id', 'user_id', 'minutes_before', 'status'])]
class LiveClassEmail extends Model
{
    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected function casts(): array
    {
        return ['minutes_before' => 'integer'];
    }
}
