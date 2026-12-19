{{-- Full-screen "working on it" moment for slow, important submits (sign in, sign up). Hidden until a form
     carrying data-loading="message" is submitted (app.js shows it, and hides it again when the browser brings
     the page back from its back/forward cache). The brand mark turns inside a spinning ring — the line drawing
     spins on its green tile; the full-colour emblem turns like a coin on a white tile. Under reduced motion it
     stays still and only the message shows. Purely visual — the form submits exactly as before. --}}
@php $logoSvg = app(\App\Services\Settings\Appearance::class)->logoIsSvg(); @endphp
<div id="loading-overlay" class="loading-overlay" role="status" aria-live="polite" hidden>
    <div class="loading-stage">
        <span class="loading-ring" aria-hidden="true"></span>
        <span @class(['loading-logo', 'is-image' => ! $logoSvg]) aria-hidden="true">
            <x-ui.site-logo :class="$logoSvg ? 'w-11 h-11' : 'h-14 w-auto'" />
        </span>
    </div>
    <p class="loading-text"><span data-loading-text>{{ __('ui.loading_wait') }}</span></p>
    <p class="loading-brand">মাসউদ আলিমী</p>
</div>
