<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id', 'action', 'auditable_type', 'auditable_id',
    'before', 'after', 'ip_address', 'user_agent',
])]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** The action in the interface language ("কোর্স সম্পাদনা"); its code name when it has none yet. */
    public static function actionLabel(string $action): string
    {
        $label = __('audit.actions.'.$action);

        return is_string($label) && $label !== 'audit.actions.'.$action ? $label : $action;
    }

    /** What the row is about ("কোর্স #7"), or null when it concerns nothing in particular. */
    public function subjectLabel(): ?string
    {
        if (! $this->auditable_type) {
            return null;
        }
        $class = class_basename($this->auditable_type);
        $label = __('audit.subjects.'.$class);

        return ($label === 'audit.subjects.'.$class ? $class : $label).' #'.bn($this->auditable_id);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
