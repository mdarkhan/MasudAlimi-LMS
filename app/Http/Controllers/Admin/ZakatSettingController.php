<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ZakatDay;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;
use App\Services\Zakat\MetalPriceService;
use App\Services\Zakat\ZakatCalculatorService;
use App\Services\Zakat\ZakatSignature;
use App\Support\Features;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Zakat control panel (owner 2026-12-20): everything Zakat-related in one admin page — the BAJUS gold/silver
 * prices and Nisab karat, the selling %, and what the printed statement shows (the donor's name field, the
 * signature box and its wording). Presentation and reference values only; the calculation stays in
 * ZakatCalculatorService and no visitor's figures are ever stored.
 */
class ZakatSettingController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly AuditLogger $audit,
        private readonly MetalPriceService $metalPrices,
        private readonly ZakatSignature $signature,
    ) {}

    public function edit(): View
    {
        return view('admin.zakat.edit', [
            'zakat' => $this->settings->group('zakat'),
            'goldUpdatedAt' => $this->settings->updatedAt('gold_price_per_gram'),
            'silverUpdatedAt' => $this->settings->updatedAt('silver_price_per_gram'),
            'metalTable' => $this->metalPrices->table(),
            'metalSyncedAt' => $this->metalPrices->syncedAt(),
            'metalChangedAt' => $this->metalPrices->changedAt(),
            'remindersOn' => Features::on('zakat_reminders'),
            'savedDays' => ZakatDay::query()->count(),
            'signUrl' => $this->signature->previewUrl(),
            'signCustom' => $this->signature->isCustom(),
        ]);
    }

    public function updatePrices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'metal_prices_auto' => ['sometimes', 'boolean'],
            'nisab_gold_karat' => ['sometimes', 'in:'.implode(',', MetalPriceService::KARATS)],
            'nisab_silver_karat' => ['sometimes', 'in:'.implode(',', MetalPriceService::KARATS)],
            // Staff type prices per ভরি (the way prices are quoted in Bangladesh); they are stored per gram.
            'gold_price_per_vori' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'silver_price_per_vori' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'zakat_sale_percent' => ['sometimes', 'numeric', 'min:1', 'max:100'],
            'currency_label' => ['required', 'string', 'max:10'],
        ]);
        $data['metal_prices_auto'] = $request->boolean('metal_prices_auto');
        $vori = ['gold' => $data['gold_price_per_vori'] ?? null, 'silver' => $data['silver_price_per_vori'] ?? null];
        unset($data['gold_price_per_vori'], $data['silver_price_per_vori']);
        if (! $data['metal_prices_auto']) {
            // Hand-typed prices. Automatic: the per-gram figures come from the BAJUS table, never from the (read-only) fields.
            $data['gold_price_per_gram'] = ZakatCalculatorService::perGramFromVori($vori['gold']);
            $data['silver_price_per_gram'] = ZakatCalculatorService::perGramFromVori($vori['silver']);
        }

        $this->settings->set($data, $request->user());
        $this->metalPrices->applyNisabKarats();
        // Audited, but rate values are not secrets — record which keys changed.
        $this->audit->log('settings.zakat_updated', null, after: [
            'currency_label' => $data['currency_label'],
            'metal_prices_auto' => $data['metal_prices_auto'],
            'nisab_gold_karat' => $data['nisab_gold_karat'] ?? null,
            'nisab_silver_karat' => $data['nisab_silver_karat'] ?? null,
            'zakat_sale_percent' => $data['zakat_sale_percent'] ?? null,
            'rates_set' => filled($data['gold_price_per_gram'] ?? null) || filled($data['silver_price_per_gram'] ?? null),
        ]);

        return back()->with('success', __('settings.saved'));
    }

    /** "Update now": read today's BAJUS prices immediately instead of waiting for the scheduled run. */
    public function sync(Request $request): RedirectResponse
    {
        $table = $this->metalPrices->sync($reason);
        $this->audit->log('settings.metal_prices_synced', null, after: ['ok' => $table !== null, 'reason' => $reason]);

        return redirect()->route('admin.zakat.edit')->with(
            $table ? 'success' : 'error',
            $table ? __('zakat.sync_done') : __('zakat.sync_failed_'.$reason),
        );
    }

    /**
     * What the printed statement shows. Empty wording falls back to the default text. The signature image may be
     * replaced by an upload (PNG/JPG/WebP, ≤ 2 MB) or reset to the bundled default.
     */
    public function updatePrint(Request $request): RedirectResponse
    {
        $request->validate([
            'zakat_sign_title' => ['nullable', 'string', 'max:60'],
            'zakat_sign_label' => ['nullable', 'string', 'max:60'],
            'sign_image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=120,min_height=40,max_width=4000,max_height=4000'],
            'sign_image_reset' => ['sometimes', 'boolean'],
        ]);
        $data = [
            'zakat_print_name' => $request->boolean('zakat_print_name'),
            'zakat_print_sign' => $request->boolean('zakat_print_sign'),
            'zakat_sign_title' => trim((string) $request->input('zakat_sign_title', '')),
            'zakat_sign_label' => trim((string) $request->input('zakat_sign_label', '')),
            'zakat_sign_image_on' => $request->boolean('zakat_sign_image_on'),
            'zakat_sign_seal' => $request->boolean('zakat_sign_seal'),
        ];

        $this->settings->set($data, $request->user());
        $image = null;
        if ($request->hasFile('sign_image')) {
            $this->signature->store($request->file('sign_image'), $request->user());
            $image = 'uploaded';
        } elseif ($request->boolean('sign_image_reset')) {
            $this->signature->reset($request->user());
            $image = 'default';
        }
        $this->audit->log('settings.zakat_print_updated', null, after: $data + ['sign_image' => $image]);

        return back()->with('success', __('settings.saved'));
    }
}
