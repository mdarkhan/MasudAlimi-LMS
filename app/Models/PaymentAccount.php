<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Where a course fee is paid (owner 2026-12-21): a Bangla QR merchant, a bKash/Nagad/Rocket number, a bank account.
 * Set up only by the super admin (Admin\PaymentAccountController); a course shows the ones it picked, or every active
 * one. The QR image lives on the uploads disk under payments/.
 */
#[Fillable(['kind', 'label', 'account_name', 'number', 'merchant_id', 'terminal_id', 'qr_path', 'instructions', 'is_active', 'sort_order'])]
class PaymentAccount extends Model
{
    public const KINDS = ['bangla_qr', 'bkash', 'nagad', 'rocket', 'bank', 'other'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function qrUrl(): ?string
    {
        return $this->qr_path ? Storage::disk(config('filesystems.uploads_disk'))->url($this->qr_path) : null;
    }

    /** Short line for lists, mails and the ledger: "বাংলা কিউআর · AJKA SHOP" / "বিকাশ · 01XXXXXXXXX". */
    public function summary(): string
    {
        return $this->label.(filled($this->number) ? ' · '.$this->number : '');
    }
}
