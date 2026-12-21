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
 *   Nisab = the weight standard × today's SELLING price of that metal, by one of the four cases the owner's ustaz
 *           set out (owner 2026-12-20, `NISAB_OPTIONS`):
 *           1. gold_only   — only gold                                    → 7.5 ভরি gold (87.48 g)
 *           2. silver_only — only silver                                  → 52.5 ভরি silver (612.36 g)
 *           3. metal_mixed — some gold and some silver, or gold/silver with cash or trade goods → 52.5 ভরি silver
 *           4. cash_goods  — only cash and/or trade goods                 → 52.5 ভরি silver
 *           The case is ALWAYS the one matching the entered assets (matchingOption) — the visitor cannot pick
 *           another (owner 2026-12-21).
 *   zakat = net × 2.5% once net ≥ Nisab. The Zakat year is always the Hijri year (owner 2026-12-20: the
 *           English-year 2.577% option was removed).
 *   due   = zakat − Zakat already paid in advance (owner 2026-12-21), never below zero. Advance Zakat is taken off the
 *           ZAKAT, not off the wealth (it is not a debt); whatever exceeds this year's Zakat is reported as
 *           `advance_left`, to be set against next year's.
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

    /** The four Nisab cases (owner's ustaz, 2026-12-20). Labels: `zakat.opt_{key}` / `zakat.opt_{key}_desc`. */
    public const NISAB_OPTIONS = ['gold_only', 'silver_only', 'metal_mixed', 'cash_goods'];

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
     * @param  array{gold?: mixed, silver?: mixed}  $customRates    the visitor's own per-gram selling price, used ONLY
     *                                                              for a metal the site has no price for (never stored)
     * @param  string|float|int|null  $advance                     Zakat already paid in advance (money)
     * @return array{
     *     gross: string, deductible: string, net: string, basis: string, rule: string,
     *     nisab: ?string, nisab_reached: bool, rate: string, zakat: string, advance: string,
     *     advance_left: string, due: string, rates_missing: bool, currency: string
     * }
     */
    public function calculate(array $assets, array $liabilities = [], array $customRates = [], string|float|int|null $advance = null): array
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

        [$basis, $rule] = $this->basisFor($assets);
        $nisab = $this->nisabValue($basis, $customRates[$basis] ?? null);
        $ratesMissing = $nisab === null;

        $rate = self::RATE;

        $reached = ! $ratesMissing && bccomp($net, '0', self::CALC_SCALE) > 0 && bccomp($net, $nisab, self::CALC_SCALE) >= 0;
        $zakat = $reached ? bcmul($net, $rate, self::CALC_SCALE) : '0';

        // Advance Zakat comes off the Zakat itself; the part beyond this year's Zakat carries to next year.
        $paid = $this->decimal($advance);
        $used = bccomp($paid, $zakat, self::CALC_SCALE) > 0 ? $zakat : $paid;
        $due = bcsub($zakat, $used, self::CALC_SCALE);

        return [
            'gross' => $this->money($gross),
            'deductible' => $this->money($deductible),
            'net' => $this->money($net),
            'basis' => $basis,
            'rule' => $rule,
            'nisab' => $nisab === null ? null : $this->money($nisab),
            'nisab_reached' => $reached,
            'rate' => $rate,
            'zakat' => $this->money($zakat),
            'advance' => $this->money($used),
            'advance_left' => $this->money(bcsub($paid, $used, self::CALC_SCALE)),
            'due' => $this->money($due),
            'rates_missing' => $ratesMissing,
            'currency' => (string) $this->settings->get('currency_label', '৳'),
        ];
    }

    /**
     * Which metal's Nisab applies: gold for case 1 (only gold), silver for the other three. The case always follows
     * the entered assets (owner 2026-12-21: no manual choice).
     *
     * @return array{0: string, 1: string} [basis, option]
     */
    public function basisFor(array $assets): array
    {
        $option = $this->matchingOption($assets);

        return [$option === 'gold_only' ? self::BASIS_GOLD : self::BASIS_SILVER, $option];
    }

    /** The Nisab case that fits the entered assets (cash_goods when nothing is entered). */
    public function matchingOption(array $assets): string
    {
        $has = fn (string $k) => bccomp($this->decimal($assets[$k] ?? null), '0', self::CALC_SCALE) > 0;
        $others = array_filter(self::assetKeys(), fn ($k) => ! in_array($k, ['gold_value', 'silver_value'], true));
        $hasOthers = (bool) array_filter($others, $has);
        $gold = $has('gold_value');
        $silver = $has('silver_value');

        return match (true) {
            $gold && ! $silver && ! $hasOthers => 'gold_only',
            $silver && ! $gold && ! $hasOthers => 'silver_only',
            $gold || $silver => 'metal_mixed',
            default => 'cash_goods',
        };
    }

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
