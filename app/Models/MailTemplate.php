<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The super admin's own wording for one mail (owner 2026-12-21). A row overrides the built-in default in
 * App\Support\MailTemplates; no row = the default. Plain text with {placeholders}; always escaped when sent.
 */
#[Fillable(['key', 'subject', 'headline', 'body', 'button', 'footnote', 'updated_by'])]
class MailTemplate extends Model {}
