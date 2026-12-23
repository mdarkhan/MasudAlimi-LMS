<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['name', 'label', 'group'])]
class Permission extends Model
{
    /** The permission in the interface language; its stored label when it has no translation. */
    public function displayLabel(): string
    {
        $label = __('roles.permissions.'.$this->name);

        return is_string($label) && $label !== 'roles.permissions.'.$this->name ? $label : (string) $this->label;
    }

    public static function groupLabel(string $group): string
    {
        $label = __('roles.permission_groups.'.$group);

        return $label !== 'roles.permission_groups.'.$group ? $label : $group;
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }
}
