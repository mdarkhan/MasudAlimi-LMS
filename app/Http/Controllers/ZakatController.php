<?php

namespace App\Http\Controllers;

use App\Http\Requests\ZakatRequest;
use App\Services\Settings\SettingService;
use App\Services\Zakat\MetalPriceService;
use App\Services\Zakat\ZakatCalculatorService;
use App\Services\Zakat\ZakatSignature;
use Illuminate\View\View;

/**
 * Public Zakat calculator. No login, and NO persistence — entered financial values are
 * used to compute a result for the request and then discarded; nothing is stored or
 * logged. The authoritative arithmetic is ZakatCalculatorService; the page mirrors it
 * client-side for a live preview using the same reference constants.
 */
class ZakatController extends Controller
{
    public function __construct(
        private readonly ZakatCalculatorService $zakat,
        private readonly SettingService $settings,
        private readonly MetalPriceService $prices,
    ) {}

    public function index(): View
    {
        return view('public.zakat', $this->pageData());
    }

    public function calculate(ZakatRequest $request): View
    {
        $result = $this->zakat->calculate(
            $request->assets(),
            $request->liabilities(),
            $request->customRates(),
            $request->input('advance_paid'),
        );

        // Only that the calculator was used — never an amount.
        app(\App\Services\Tracking\Tracking::class)->now('zakat_calculate');

        return view('public.zakat', array_merge($this->pageData(), [
            'result' => $result,
            'old' => $request->all(),
        ]));
    }

    /** Reference data the form + client preview need (prices, constants, currency). */
    private function pageData(): array
    {
        $table = $this->settings->get('metal_prices_auto') ? $this->prices->table() : null;

        return [
            'currency' => (string) $this->settings->get('currency_label', '৳'),
            // BAJUS (or hand-typed) price per gram for the Nisab karat, and the selling-price factor applied to it.
            'goldRate' => $this->settings->get('gold_price_per_gram'),
            'silverRate' => $this->settings->get('silver_price_per_gram'),
            'saleFactor' => $this->zakat->saleFactor(),
            'goldNisab' => $this->zakat->nisabValue(ZakatCalculatorService::BASIS_GOLD),
            'silverNisab' => $this->zakat->nisabValue(ZakatCalculatorService::BASIS_SILVER),
            'pricesUpdatedAt' => $table ? $this->prices->syncedAt() : ($this->settings->updatedAt('silver_price_per_gram') ?? $this->settings->updatedAt('gold_price_per_gram')),
            // Daily BAJUS table (per gram, per karat) for the price card and the weight helper; null until the first read.
            'metalTable' => $table,
            'nisabKarat' => ['gold' => $this->prices->karat('gold'), 'silver' => $this->prices->karat('silver')],
            'karats' => MetalPriceService::KARATS,
            'assetGroups' => ZakatCalculatorService::ASSET_GROUPS,
            'liabilityKeys' => ZakatCalculatorService::LIABILITY_KEYS,
            'nisabOptions' => ZakatCalculatorService::NISAB_OPTIONS,
            // What the printed statement shows (admin → যাকাত). Empty wording = the default text.
            'printOpts' => [
                'name' => (bool) $this->settings->get('zakat_print_name', true),
                'sign' => (bool) $this->settings->get('zakat_print_sign', true),
                'signTitle' => filled($t = trim((string) $this->settings->get('zakat_sign_title', ''))) ? $t : __('zakat.p_sign_title'),
                'signLabel' => filled($l = trim((string) $this->settings->get('zakat_sign_label', ''))) ? $l : __('zakat.p_sign'),
                'signImage' => app(ZakatSignature::class)->url(),
                'seal' => (bool) $this->settings->get('zakat_sign_seal', true),
            ],
            'constants' => [
                'gold_nisab_grams' => ZakatCalculatorService::NISAB_GOLD_GRAMS,
                'silver_nisab_grams' => ZakatCalculatorService::NISAB_SILVER_GRAMS,
                'vori_to_gram' => ZakatCalculatorService::VORI_TO_GRAM,
                'rate' => ZakatCalculatorService::RATE,
            ],
        ];
    }
}
