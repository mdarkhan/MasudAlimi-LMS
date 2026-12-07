<?php

namespace App\Services\Zakat;

use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Today's gold and silver prices for the Zakat calculator, read from the official BAJUS rate page
 * (Bangladesh Jewellers Association — the source jewellers' own price pages quote). Owner decision
 * 2026-12-08: the owner computes with 22-karat hallmarked prices.
 *
 * - One small page read, twice a day (`zakat:sync-metal-prices`). Prices are per gram, in Taka.
 * - Every figure is sanity-checked (sensible range, karats in falling order, no sudden ±40% jump) before
 *   anything is saved; a page that changed shape or a glitch leaves yesterday's prices in place.
 * - Only while `metal_prices_auto` is on. Turning it off in Settings → Zakat lets staff type prices by hand.
 * - If no good read for 2 days, super admins get ONE bell (reset after the next good read).
 *
 * This class is the only writer of the metal_prices_* settings; it also writes gold/silver_price_per_gram
 * (the per-gram prices the calculator's Nisab uses) from the karat chosen for the Nisab.
 */
class MetalPriceService
{
    public const SOURCE_URL = 'https://www.bajus.org/gold-price';
    public const KARATS = ['22k', '21k', '18k', 'traditional'];

    /** Per-gram bounds a real price must fall in (Taka). Far outside today's levels on both sides. */
    private const BOUNDS = ['gold' => [2000, 200000], 'silver' => [20, 5000]];

    private const MAX_JUMP = 0.40;
    private const ALERT_AFTER_HOURS = 48;

    public function __construct(
        private readonly SettingService $settings,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Fetch, check and save. Returns the saved table, or null when nothing was saved
     * ($reason says why: 'off' | 'fetch' | 'parse' | 'jump').
     *
     * @return array{gold: array<string, string>, silver: array<string, string>}|null
     */
    public function sync(?string &$reason = null): ?array
    {
        if (! $this->settings->get('metal_prices_auto')) {
            $reason = 'off';

            return null;
        }

        try {
            $response = Http::timeout(20)->retry(2, 2000, throw: false)->get(self::SOURCE_URL);
        } catch (\Throwable $e) {
            return $this->failed($reason = 'fetch', $e::class);
        }
        if (! $response->successful()) {
            return $this->failed($reason = 'fetch', 'HTTP '.$response->status());
        }

        $prices = $this->parse($response->body());
        if ($prices === null) {
            return $this->failed($reason = 'parse', 'unexpected page layout');
        }

        $previous = $this->table();
        if ($previous !== null && $this->jumped($previous, $prices)) {
            return $this->failed($reason = 'jump', 'price moved more than '.(self::MAX_JUMP * 100).'%');
        }

        $this->save($prices, $previous);

        return $prices;
    }

    /**
     * Read the per-gram table out of the BAJUS page.
     *
     * @return array{gold: array<string, string>, silver: array<string, string>}|null
     */
    public function parse(string $html): ?array
    {
        $text = preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $html) ?? '';
        // Every tag becomes a space, so adjacent table cells ("Gold</td><td>12,005") never run together.
        $text = html_entity_decode(preg_replace('/<[^>]*>/', ' ', $text) ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';

        $out = [];
        foreach (['gold' => 'Gold', 'silver' => 'Silver'] as $metal => $word) {
            foreach (self::KARATS as $karat) {
                $label = $karat === 'traditional' ? 'TRADITIONAL\s+'.$word : (int) $karat.'\s+KARAT\s+'.$word;
                // e.g. "22 KARAT Gold CADMIUM (HALLMARKED GOLD) 17,955 BDT/GRAM"
                if (! preg_match('/'.$label.'\b[^0-9]{0,60}?([0-9][0-9,]*(?:\.[0-9]+)?)\s*BDT\s*\/\s*GRAM/i', $text, $m)) {
                    return null;
                }
                $out[$metal][$karat] = str_replace(',', '', $m[1]);
            }
        }

        return $this->plausible($out) ? $out : null;
    }

    /**
     * The saved per-karat table, or null if there has never been a good read.
     *
     * @return array{gold: array<string, string>, silver: array<string, string>}|null
     */
    public function table(): ?array
    {
        $raw = (string) $this->settings->get('metal_prices_json');
        $data = $raw === '' ? null : json_decode($raw, true);

        return is_array($data) && isset($data['gold'], $data['silver']) ? $data : null;
    }

    /** Re-point the Nisab prices at the chosen karats (used when staff change the karat). */
    public function applyNisabKarats(): void
    {
        $table = $this->table();
        if ($table === null || ! $this->settings->get('metal_prices_auto')) {
            return;
        }
        $this->settings->set([
            'gold_price_per_gram' => $table['gold'][$this->karat('gold')] ?? null,
            'silver_price_per_gram' => $table['silver'][$this->karat('silver')] ?? null,
        ]);
    }

    public function karat(string $metal): string
    {
        $k = (string) $this->settings->get($metal === 'gold' ? 'nisab_gold_karat' : 'nisab_silver_karat');

        return in_array($k, self::KARATS, true) ? $k : '22k';
    }

    public function syncedAt(): ?CarbonImmutable
    {
        $v = (string) $this->settings->get('metal_prices_synced_at');

        return $v === '' ? null : CarbonImmutable::parse($v);
    }

    public function changedAt(): ?CarbonImmutable
    {
        $v = (string) $this->settings->get('metal_prices_changed_at');

        return $v === '' ? null : CarbonImmutable::parse($v);
    }

    /** @param  array{gold: array<string, string>, silver: array<string, string>}|null  $previous */
    private function save(array $prices, ?array $previous): void
    {
        $now = CarbonImmutable::now();
        $values = [
            'metal_prices_json' => json_encode($prices),
            'metal_prices_synced_at' => $now->toIso8601String(),
            'metal_prices_alerted' => false,
            'gold_price_per_gram' => $prices['gold'][$this->karat('gold')],
            'silver_price_per_gram' => $prices['silver'][$this->karat('silver')],
        ];
        if ($previous !== $prices) {
            $values['metal_prices_changed_at'] = $now->toIso8601String();
        }
        $this->settings->set($values);
    }

    /** Sensible range, and purer metal never cheaper than less pure. */
    private function plausible(array $p): bool
    {
        foreach (['gold', 'silver'] as $metal) {
            [$lo, $hi] = self::BOUNDS[$metal];
            $last = INF;
            foreach (self::KARATS as $karat) {
                $v = (float) ($p[$metal][$karat] ?? 0);
                if ($v < $lo || $v > $hi || $v > $last) {
                    return false;
                }
                $last = $v;
            }
        }

        return true;
    }

    private function jumped(array $old, array $new): bool
    {
        foreach (['gold', 'silver'] as $metal) {
            $a = (float) ($old[$metal]['22k'] ?? 0);
            $b = (float) ($new[$metal]['22k'] ?? 0);
            if ($a > 0 && abs($b - $a) / $a > self::MAX_JUMP) {
                return true;
            }
        }

        return false;
    }

    private function failed(string $reason, string $detail): null
    {
        Log::warning('Metal price sync failed', ['reason' => $reason, 'detail' => $detail]);

        $last = $this->syncedAt();
        $stale = $last === null || $last->lt(CarbonImmutable::now()->subHours(self::ALERT_AFTER_HOURS));
        if ($stale && ! $this->settings->get('metal_prices_alerted')) {
            $this->settings->set(['metal_prices_alerted' => true]);
            $admins = User::query()
                ->whereHas('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))
                ->where('status', User::STATUS_ACTIVE)
                ->get();
            foreach ($admins as $admin) {
                $this->notifications->notify(
                    $admin,
                    'metal_price_alert',
                    __('zakat.sync_alert_title'),
                    __('zakat.sync_alert_body'),
                    route('admin.settings.edit').'#zakat',
                    'metal_price_alert',
                    1,
                );
            }
        }

        return null;
    }
}
