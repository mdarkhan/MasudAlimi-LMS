<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['faq_id', 'user_id', 'helpful'])]
class FaqVote extends Model
{
    protected function casts(): array
    {
        return ['helpful' => 'boolean'];
    }
}
