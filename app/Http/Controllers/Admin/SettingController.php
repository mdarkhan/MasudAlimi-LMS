<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\SettingService;
use App\Services\Zakat\MetalPriceService;
use App\Services\Zakat\ZakatCalculatorService;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Admin settings for the public modules: general, Zakat reference rates, and the
 * calendar. Secrets (SMTP password, APP_KEY, DB credentials) live in the environment and
 * are NEVER editable here (brief §44) — the mail section only reports configured/not.
 */
class SettingController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly AuditLogger $audit,
        private readonly MetalPriceService $metalPrices,
    ) {}

    public function edit(): View
    {
        return view('admin.settings.edit', [
            'general' => $this->settings->group('general'),
            'about' => $this->settings->group('about'),
            'zakat' => $this->settings->group('zakat'),
            'calendar' => $this->settings->group('calendar'),
            'goldUpdatedAt' => $this->settings->updatedAt('gold_price_per_gram'),
            'silverUpdatedAt' => $this->settings->updatedAt('silver_price_per_gram'),
            'metalTable' => $this->metalPrices->table(),
            'metalSyncedAt' => $this->metalPrices->syncedAt(),
            'metalChangedAt' => $this->metalPrices->changedAt(),
            // Diagnostic only — never the credential values themselves.
            'mail' => [
                // SMTP set on super admin → Email setup (MailSettings), or by the server environment. The old check read
                // config('mail.mailer'), a key Laravel does not have (it is mail.default), so it always said "incomplete".
                'configured' => app(\App\Services\Settings\MailSettings::class)->configured()
                    || (config('mail.default') === 'smtp' && filled(config('mail.mailers.smtp.host'))),
                'from' => filled($this->settings->get('mail_from_address')) || filled(config('mail.from.address')),
                'ustaz' => filled($this->settings->get('ustaz_email')) || filled(config('mail.ustaz_email')),
                'contact' => filled($this->settings->get('contact_email')) || filled($this->settings->get('ustaz_email')) || filled(config('mail.ustaz_email')),
            ],
        ]);
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $data = $request->validate([
            // Each settings card posts only its own fields; a card without the site title must not wipe it.
            'site_title' => ['sometimes', 'required', 'string', 'max:150'],
            'site_tagline' => ['nullable', 'string', 'max:250'],
            'telegram_url' => ['nullable', 'url', 'max:250'],
            'whatsapp_url' => ['nullable', 'url', 'max:250'],
            'facebook_page_url' => ['nullable', 'url', 'max:250'],
            'facebook_group_url' => ['nullable', 'url', 'max:250'],
            'hero_title_pre_bn' => ['nullable', 'string', 'max:120'],
            'hero_title_emphasis_bn' => ['nullable', 'string', 'max:120'],
            'hero_subtitle_bn' => ['nullable', 'string', 'max:300'],
            'hero_title_pre_en' => ['nullable', 'string', 'max:120'],
            'hero_title_emphasis_en' => ['nullable', 'string', 'max:120'],
            'hero_subtitle_en' => ['nullable', 'string', 'max:300'],
            'dev_name_bn' => ['nullable', 'string', 'max:100'],
            'dev_name_en' => ['nullable', 'string', 'max:100'],
            'dev_whatsapp_url' => ['nullable', 'url', 'max:250'],
            'dev_linkedin_url' => ['nullable', 'url', 'max:250'],
            'ustaz_email' => ['nullable', 'email', 'max:190'],
            'contact_email' => ['nullable', 'email', 'max:190'],
            // Only the code itself (letters, digits, - and _): never markup in the page head.
            'google_site_verification' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'bing_site_verification' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ]);

        $this->settings->set($data, $request->user());
        $this->audit->log('settings.general_updated', null, after: ['keys' => array_keys($data)]);

        return back()->with('success', __('settings.saved'));
    }

    public function updateAbout(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'about_bio' => ['nullable', 'string', 'max:20000'],   // HTML from the rich editor
            'about_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $oldPhoto = $this->settings->get('about_photo');
        // Reduced to the safe allow-list on save (and again on display), so the stored value is always clean.
        $values = ['about_bio' => RichText::toHtml($data['about_bio'] ?? '')];

        if ($request->hasFile('about_photo')) {
            $values['about_photo'] = $request->file('about_photo')->store('about', config('filesystems.uploads_disk'));
        }

        $this->settings->set($values, $request->user());

        // Only remove the old file once the new one is safely saved, and only if it changed.
        if ($oldPhoto && ($values['about_photo'] ?? $oldPhoto) !== $oldPhoto) {
            Storage::disk(config('filesystems.uploads_disk'))->delete($oldPhoto);
        }

        $this->audit->log('settings.about_updated', null, after: ['keys' => array_keys($values)]);

        return back()->with('success', __('settings.saved'));
    }

    public function updateZakat(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'metal_prices_auto' => ['sometimes', 'boolean'],
            'nisab_gold_karat' => ['sometimes', 'in:'.implode(',', MetalPriceService::KARATS)],
            'nisab_silver_karat' => ['sometimes', 'in:'.implode(',', MetalPriceService::KARATS)],
            // Staff type prices per ভরি (the way prices are quoted in Bangladesh); they are stored per gram.
            'gold_price_per_vori' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'silver_price_per_vori' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'zakat_sale_percent' => ['sometimes', 'numeric', 'min:1', 'max:100'],
            'nisab_basis' => ['required', 'in:gold,silver'],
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
            'nisab_basis' => $data['nisab_basis'],
            'currency_label' => $data['currency_label'],
            'metal_prices_auto' => $data['metal_prices_auto'],
            'nisab_gold_karat' => $data['nisab_gold_karat'] ?? null,
            'nisab_silver_karat' => $data['nisab_silver_karat'] ?? null,
            'zakat_sale_percent' => $data['zakat_sale_percent'] ?? null,
            'rates_set' => filled($data['gold_price_per_gram'] ?? null) || filled($data['silver_price_per_gram'] ?? null),
        ]);

        return back()->with('success', __('settings.saved'));
    }

    /** "Update now": read today's BAJUS prices immediately instead of waiting for the twice-daily run. */
    public function syncMetalPrices(Request $request): RedirectResponse
    {
        $table = $this->metalPrices->sync($reason);
        $this->audit->log('settings.metal_prices_synced', null, after: ['ok' => $table !== null, 'reason' => $reason]);

        return redirect()->to(route('admin.settings.edit').'#zakat')->with(
            $table ? 'success' : 'error',
            $table ? __('zakat.sync_done') : __('zakat.sync_failed_'.$reason),
        );
    }

    public function updateCalendar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'calendar_latitude' => ['required', 'numeric', 'between:-90,90'],
            'calendar_longitude' => ['required', 'numeric', 'between:-180,180'],
            'calendar_timezone' => ['required', 'timezone'],
            'calendar_location_label' => ['nullable', 'string', 'max:100'],
            'prayer_fajr_angle' => ['sometimes', 'required', 'numeric', 'between:10,22'],
            'prayer_isha_angle' => ['sometimes', 'required', 'numeric', 'between:10,22'],
            'prayer_asr_factor' => ['sometimes', 'required', 'integer', 'in:1,2'],
            // Bounded to keep an ordinary admin from setting an extreme offset (brief §39).
            'hijri_offset_days' => ['required', 'integer', 'in:-1,0,1'],
        ]);

        $this->settings->set($data, $request->user());
        $this->audit->log('settings.calendar_updated', null, after: [
            'hijri_offset_days' => $data['hijri_offset_days'],
            'timezone' => $data['calendar_timezone'],
        ]);

        return back()->with('success', __('settings.saved'));
    }
}
