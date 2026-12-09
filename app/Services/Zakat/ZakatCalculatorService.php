<?php

namespace App\Services\Zakat;

use App\Services\Settings\SettingService;

/**
 * The authoritative Zakat calculation. Money arithmetic is done with BCMath on decimal
 * STRINGS — never binary floats — so totals are exact to the currency's minor unit.
 * The browser mirrors these formulas for a live preview, but this class is the truth
 * and the thing the tests exercise.
 *
 * The model (owner 2026-12-09, after studying the detailed Bangladeshi calculators):
 *
 *   net   = Σ zakatable assets (ASSET_KEYS) − Σ deductible debts (LIABILITY_KEYS, only what falls due within
 *           the coming year), never below zero
 *   Nisab = the weight standard × today's SELLING price of that metal:
 *           - only gold and nothing else zakatable  → gold standard  (87.48 g = 7.5 ভরি)
 *           - only silver and nothing else          → silver standard (612.36 g = 52.5 ভরি)
 *           - anything mixed (cash, trade goods, …)  → the site's `nisab_basis` (silver by default — the standard
 *             most Bangladeshi scholars use, and the one that favours the poor)
 *   due   = net × rate once net ≥ Nisab; rate 2.5% for a lunar (Hijri) Zakat year, 2.577% when the person keeps a
 *           solar (English) year — the same 2.5% stretched over the 11 extra days (365.2425 / 354.367).
 *
 * "Selling price" = what the metal would fetch today: the BAJUS rate × `zakat_sale_percent` (default 83 %,
 * because selling old jewellery back usually loses about 17 %). The same factor values the Nisab, so for a
 * gold-only owner the comparison is exactly "7.5 ভরি or more".
 *
 * Documented constants (kept here, never scattered through Blade/JS):
 *   - Nisab of gold  = 20 mithqāl ≈ 87.48 g  = 7.5 ভরি
 *   - Nisab of silver = 200 dirham ≈ 612.36 g = 52.5 ভরি
 *   - 1 ভরি (bhori/tola) = 11.664 g = 16 আনা = 96 রতি, the value used in Bangladesh
 */
class ZakatCalculatorService
{
    public const NISAB_GOLD_GRAMS = '87.48';
    public const NISAB_SILVER_GRAMS = '612.36';
    public const VORI_TO_GRAM = '11.664';
    public const RATE = '0.025';
    public const RATE_SOLAR = '0.02577';

    public const YEAR_LUNAR = 'lunar';
    public const YEAR_SOLAR = 'solar';

    /** Working precision; results are rounded to money scale for presentation. */
    private const CALC_SCALE = 6;
    private const MONEY_SCALE = 2;

    /**
     * Zakatable assets, grouped for display. Every value is in money (the weight helper turns grams/ভরি into money
     * in the browser). Labels live in lang/{bn,en}/zakat.php as `a_{key}` (+ `a_{key}_hint`).
     */
    public const ASSET_GROUPS = [
        'metals' => ['gold_value', 'silver_value'],
        'cash' => ['cash', 'foreign_currency', 'bank', 'savings_certificates', 'insurance', 'provident_fund'],
        'dues' => ['loans_given', 'amanah', 'rent_deposit', 'other_deposits'],
        'business' => ['business_cash', 'receivables', 'inventory', 'trade_assets'],
        'investments' => ['partnership', 'shares_trading', 'shares_dividend'],
        'other' => ['other'],
    ];

    /** Debts that may be subtracted — only the part due within the coming year. Labels: `l_{key}`. */
    public const LIABILITY_KEYS = [
        'debt_personal', 'debt_business', 'debt_installments', 'mahr', 'wages', 'bills', 'past_zakat',
    ];

    public const BASIS_GOLD = 'gold';
    public const BASIS_SILVER = 'silver';

    public function __construct(private readonly SettingService $settings) {}

    /** @return list<string> */
    public static function assetKeys(): array
    {
        return array_merge(...array_values(self::ASSET_GROUPS));
    }

    /**
     * @param  array<string, string|float|int|null>  $assets       keyed by assetKeys() (money)
     * @param  array<string, string|float|int|null>  $liabilities  keyed by LIABILITY_KEYS (money)
     * @param  string|null  $year                                  'lunar' (default) | 'solar'
     * @param  array{gold?: mixed, silver?: mixed}  $customRates    the visitor's own per-gram selling price, used ONLY
     *                                                              for a metal the site has no price for (never stored)
     * @param  string|null  $basisChoice                           the visitor's Nisab metal: 'gold' | 'silver', or
     *                                                              null / 'auto' = the automatic rule (basisFor)
     * @return array{
     *     gross: string, deductible: string, net: string, basis: string, rule: string,
     *     nisab: ?string, nisab_reached: bool, rate: string, year: string, due: string,
     *     rates_missing: bool, currency: string
     * }
     */
    public function calculate(array $assets, array $liabilities = [], ?string $year = null, array $customRates = [], ?string $basisChoice = null): array
    {
        $gross = '0';
        foreach (self::assetKeys() as $key) {
            $gross = bcadd($gross, $this->decimal($assets[$key] ?? null), self::CALC_SCALE);
        }

        $liab = '0';
        foreach (self::LIABILITY_KEYS as $key) {
            $liab = bcadd($liab, $this->decimal($liabilities[$key] ?? null), self::CALC_SCALE);
        }
        // Debts never make net negative — the deductible part is capped at the gross.
        $deductible = bccomp($liab, $gross, self::CALC_SCALE) > 0 ? $gross : $liab;
        $net = bcsub($gross, $deductible, self::CALC_SCALE);

        [$basis, $rule] = $this->basisFor($assets, $basisChoice);
        $nisab = $this->nisabValue($basis, $customRates[$basis] ?? null);
        $ratesMissing = $nisab === null;

        $year = $year === self::YEAR_SOLAR ? self::YEAR_SOLAR : self::YEAR_LUNAR;
        $rate = $year === self::YEAR_SOLAR ? self::RATE_SOLAR : self::RATE;

        $reached = ! $ratesMissing && bccomp($net, '0', self::CALC_SCALE) > 0 && bccomp($net, $nisab, self::CALC_SCALE) >= 0;
        $due = $reached ? bcmul($net, $rate, self::CALC_SCALE) : '0';

        return [
            'gross' => $this->money($gross),
            'deductible' => $this->money($deductible),
            'net' => $this->money($net),
            'basis' => $basis,
            'rule' => $rule,
            'nisab' => $nisab === null ? null : $this->money($nisab),
            'nisab_reached' => $reached,
            'rate' => $rate,
            'year' => $year,
            'due' => $this->money($due),
            'rates_missing' => $ratesMissing,
            'currency' => (string) $this->settings->get('currency_label', '৳'),
        ];
    }

    /**
     * Which metal's Nisab applies. The visitor may choose gold or silver themselves (owner 2026-12-09); otherwise
     * (null / 'auto') gold alone → gold, silver alone → silver, anything else → the site's basis.
     *
     * @return array{0: string, 1: string} [basis, rule] — rule is 'chosen' | 'gold_only' | 'silver_only' | 'mixed'
     */
    public function basisFor(array $assets, ?string $choice = null): array
    {
        if ($choice === self::BASIS_GOLD || $choice === self::BASIS_SILVER) {
            return [$choice, 'chosen'];
        }

        $has = fn (string $k) => bccomp($this->decimal($assets[$k] ?? null), '0', self::CALC_SCALE) > 0;
        $others = array_filter(self::assetKeys(), fn ($k) => ! in_array($k, ['gold_value', 'silver_value'], true));
        $hasOthers = (bool) array_filter($others, $has);

        if (! $hasOthers && $has('gold_value') && ! $has('silver_value')) {
            return [self::BASIS_GOLD, 'gold_only'];
        }
        if (! $hasOthers && $has('silver_value') && ! $has('gold_value')) {
            return [self::BASIS_SILVER, 'silver_only'];
        }

        $site = (string) $this->settings->get('nisab_basis', self::BASIS_SILVER);

        return [$site === self::BASIS_GOLD ? self::BASIS_GOLD : self::BASIS_SILVER, 'mixed'];
    }

    /** The selling-price factor (e.g. '0.83'), from `zakat_sale_percent` clamped to 1–100. */
    public function saleFactor(): string
    {
        $p = $this->decimal($this->settings->get('zakat_sale_percent', '83'));
        if (bccomp($p, '1', self::CALC_SCALE) < 0 || bccomp($p, '100', self::CALC_SCALE) > 0) {
            $p = '100';
        }

        return bcdiv($p, '100', self::CALC_SCALE);
    }

    /**
     * Today's SELLING price per gram for a metal (the site's price × saleFactor), or null when none is set.
     */
    public function salePricePerGram(string $basis): ?string
    {
        $rate = $this->settings->get($basis === self::BASIS_GOLD ? 'gold_price_per_gram' : 'silver_price_per_gram');
        if ($rate === null || $rate === '' || bccomp($this->decimal($rate), '0', self::CALC_SCALE) <= 0) {
            return null;
        }

        return bcmul($this->decimal($rate), $this->saleFactor(), self::CALC_SCALE);
    }

    /**
     * Nisab value in currency for the given metal, or null when that metal has no price (or zero) — the calculator
     * then fails safe with a warning rather than inventing a threshold. A visitor's own figure is already a selling
     * price per gram and is used only when the site has none for that metal.
     */
    public function nisabValue(string $basis, string|float|int|null $customRate = null): ?string
    {
        $grams = $basis === self::BASIS_GOLD ? self::NISAB_GOLD_GRAMS : self::NISAB_SILVER_GRAMS;

        $rate = $this->salePricePerGram($basis);
        if ($rate === null) {
            if ($customRate === null || $customRate === '' || bccomp($this->decimal($customRate), '0', self::CALC_SCALE) <= 0) {
                return null;
            }
            $rate = $this->decimal($customRate);
        }

        return bcmul($grams, $rate, self::CALC_SCALE);
    }

    /** Convert ভরি to grams using the documented Bangladesh constant. */
    public function voriToGrams(string|float|int|null $vori): string
    {
        return bcmul($this->decimal($vori), self::VORI_TO_GRAM, 4);
    }

    /** Per-gram → per-ভরি, rounded to whole Taka (the way BAJUS announces it). */
    public static function perVori(string|float|int|null $perGram): int
    {
        return (int) round((float) $perGram * (float) self::VORI_TO_GRAM);
    }

    /** Per-ভরি → per-gram (for prices staff type per ভরি). */
    public static function perGramFromVori(string|float|int|null $perVori): ?string
    {
        if ($perVori === null || $perVori === '' || ! is_numeric($perVori)) {
            return null;
        }

        return rtrim(rtrim(bcdiv((string) $perVori, self::VORI_TO_GRAM, 4), '0'), '.');
    }

    /**
     * Normalise any input to a safe, non-negative decimal string. Commas and spaces are
     * stripped; non-numeric or negative values become '0' so a crafted input can never
     * corrupt the arithmetic.
     */
    private function decimal(string|float|int|null $value): string
    {
        if ($value === null) {
            return '0';
        }

        $clean = str_replace([',', ' '], '', (string) $value);

        if (! is_numeric($clean) || bccomp($clean, '0', self::CALC_SCALE) < 0) {
            return '0';
        }

        return $clean;
    }

    private function money(string $value): string
    {
        // Round half-up to the money scale (bcmath truncates, so add half a unit first).
        $half = '0.'.str_repeat('0', self::MONEY_SCALE).'5';

        return bcadd($value, bccomp($value, '0', self::CALC_SCALE) >= 0 ? $half : "-$half", self::MONEY_SCALE);
    }
}
