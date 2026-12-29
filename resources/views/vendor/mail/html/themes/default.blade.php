{{-- Only this mail's own tone is written out: every rule here is matched against the whole mail, which costs time. --}}
@php($tones = isset($look) ? \Illuminate\Support\Arr::only(\App\Support\MailLook::TONES, [$look['tone']]) : \App\Support\MailLook::TONES)
/*
 * মাসউদ আলিমী — mail theme (a Blade view so the tones come from App\Support\MailLook). Inlined into every element by Laravel's CSS inliner, so it works in
 * clients that strip <style>. Palette = the site's "manuscript" tokens (ink #1F2A26, malachite
 * #0F6B4F, paper #F5F7F4, cloud #DCE3DE). Kalpurush is loaded by an @font-face in layout.blade.php
 * (Apple Mail, iOS, Outlook for Mac, Thunderbird, Samsung Mail); Gmail ignores web fonts and falls
 * back to the reader's Bengali system font — the stack below lists the closest ones.
 */

body,
body *:not(html):not(style):not(br):not(tr):not(code) {
    box-sizing: border-box;
    font-family: 'Kalpurush', 'Noto Sans Bengali', 'Hind Siliguri', 'Nirmala UI', 'Vrinda', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
    position: relative;
}

body {
    -webkit-text-size-adjust: none;
    background-color: #EAF0EC;
    color: #3B4A44;
    height: 100%;
    line-height: 1.6;
    margin: 0;
    padding: 0;
    width: 100% !important;
}

p,
ul,
ol,
blockquote {
    line-height: 1.75;
    text-align: start;
}

a {
    color: #0F6B4F;
}

a img {
    border: none;
}

/* Typography */

h1 {
    color: #1F2A26;
    font-size: 22px;
    font-weight: bold;
    line-height: 1.35;
    margin-top: 0;
    margin-bottom: 12px;
    text-align: start;
}

h2 {
    color: #1F2A26;
    font-size: 19px;
    font-weight: bold;
    margin-top: 0;
    text-align: start;
}

h3 {
    color: #1F2A26;
    font-size: 17px;
    font-weight: bold;
    margin-top: 0;
    text-align: start;
}

p {
    color: #3B4A44;
    font-size: 16px;
    line-height: 1.65;
    margin-top: 0;
    margin-bottom: 12px;
    text-align: start;
}

p.sub {
    font-size: 13px;
}

img {
    max-width: 100%;
}

/* Layout */

.wrapper {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    background-color: #EAF0EC;
    margin: 0;
    padding: 0;
    width: 100%;
}

.content {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    margin: 0;
    padding: 0;
    width: 100%;
}

/* Header */

.header {
    padding: 16px 0 12px;
    text-align: center;
}

.header a {
    color: #0F6B4F;
    font-size: 24px;
    font-weight: bold;
    text-decoration: none;
}

.brand-name {
    color: #0F6B4F;
    font-size: 21px;
    font-weight: bold;
    line-height: 1.2;
}

.brand-tag {
    color: #6B7A74;
    font-size: 13px;
    letter-spacing: 0.4px;
}

/* Body */

.body {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    background-color: #EAF0EC;
    border-bottom: 1px solid #EAF0EC;
    border-top: 1px solid #EAF0EC;
    margin: 0;
    padding: 0;
    width: 100%;
}

.inner-body {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 580px;
    background-color: #ffffff;
    border: 1px solid #DCE3DE;
    border-radius: 14px;
    box-shadow: 0 6px 24px rgba(31, 42, 38, 0.08);
    margin: 0 auto;
    padding: 0;
    width: 580px;
}

.inner-body a {
    word-break: break-word;
}

/* Subcopy */

.subcopy {
    border-top: 1px solid #E4EAE6;
    margin-top: 18px;
    padding-top: 14px;
}

.subcopy p {
    color: #6B7A74;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 0;
}

/* Footer */

.footer {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 580px;
    margin: 0 auto;
    padding: 0;
    text-align: center;
    width: 580px;
}

.footer p {
    color: #6B7A74;
    font-size: 13px;
    line-height: 1.7;
    margin-bottom: 4px;
    text-align: center;
}

.footer a {
    color: #0F6B4F;
    font-weight: bold;
    text-decoration: none;
}

/* Tables */

.table table {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    background-color: #F5F7F4;
    border: 1px solid #DCE3DE;
    border-radius: 10px;
    margin: 4px auto 16px;
    width: 100%;
}

.table th {
    border-bottom: 1px solid #DCE3DE;
    margin: 0;
    padding: 0;
}

.table td {
    border-bottom: 1px solid #E4EAE6;
    color: #3B4A44;
    font-size: 16px;
    line-height: 1.6;
    margin: 0;
    padding: 8px 14px;
}

.table td strong {
    color: #1F2A26;
}


.content-cell {
    max-width: 100vw;
    padding: 22px 30px 24px;
}

/* Facts, two in a row */

.details {
    background-color: #F5F7F4;
    border: 1px solid #DCE3DE;
    border-radius: 10px;
    margin: 4px 0 16px;
    width: 100%;
}

.details-title {
    background-color: #E6F0EB;
    color: #0F6B4F;
    font-size: 14px;
    font-weight: bold;
    line-height: 1.4;
    padding: 6px 14px;
}

.details-cell {
    color: #1F2A26;
    font-size: 15px;
    line-height: 1.4;
    padding: 7px 14px;
    word-break: break-word;
}

.details-label {
    color: #5B6A64;
    font-size: 13px;
}

/* Buttons */

.action {
    -premailer-cellpadding: 0;
    -premailer-cellspacing: 0;
    -premailer-width: 100%;
    float: unset;
    margin: 18px auto;
    padding: 0;
    text-align: center;
    width: 100%;
}

.button {
    -webkit-text-size-adjust: none;
    border-radius: 10px;
    color: #ffffff;
    display: inline-block;
    font-size: 17px;
    font-weight: bold;
    overflow: hidden;
    text-decoration: none;
}

.button-blue,
.button-primary,
.button-green,
.button-success {
    background-color: #0F6B4F;
    border-bottom: 13px solid #0F6B4F;
    border-left: 34px solid #0F6B4F;
    border-right: 34px solid #0F6B4F;
    border-top: 13px solid #0F6B4F;
}

.button-red,
.button-error {
    background-color: #B4232C;
    border-bottom: 13px solid #B4232C;
    border-left: 34px solid #B4232C;
    border-right: 34px solid #B4232C;
    border-top: 13px solid #B4232C;
}

/* Panels */

.panel {
    margin: 0 0 14px;
}

.panel-content {
    background-color: #EEF6F2;
    border-radius: 10px;
    color: #3B4A44;
    padding: 10px 16px;
}

.panel-content p {
    color: #3B4A44;
    font-size: 15px;
}

.panel-item {
    padding: 0;
}

.panel-item p:last-of-type {
    margin-bottom: 0;
    padding-bottom: 0;
}

/* The one-time code */

.code-box {
    background-color: #EEF6F2;
    border: 2px dashed #0F6B4F;
    border-radius: 14px;
    margin: 6px 0 16px;
    padding: 16px 12px 14px;
    text-align: center;
}

.code-label {
    color: #4A5A53;
    font-size: 14px;
    margin-bottom: 6px;
}

.code-digits {
    color: #0F6B4F;
    font-family: 'SFMono-Regular', Menlo, Consolas, 'Courier New', monospace !important;
    font-size: 38px;
    font-weight: bold;
    letter-spacing: 12px;
    line-height: 1.2;
    padding-left: 12px;
}

.code-meta {
    color: #6B7A74;
    font-size: 13px;
    margin-top: 6px;
}

.or-line {
    color: #6B7A74;
    font-size: 14px;
    margin: 4px 0 0;
    text-align: center;
}

.link-fallback {
    color: #6B7A74;
    font-size: 13px;
    line-height: 1.6;
    word-break: break-all;
}

.greeting {
    color: #1F2A26;
    font-size: 17px;
    font-weight: bold;
    margin-bottom: 10px;
}

.salam {
    font-size: 17px;
    font-weight: bold;
    margin-bottom: 0;
}

/* The coloured top: a sign in a white circle and the headline */

.hero {
    border-radius: 13px 13px 0 0;
    padding: 20px 26px 18px;
    text-align: center;
}

.hero-badge {
    background-color: #ffffff;
    border-radius: 27px;
    display: inline-block;
    font-size: 27px;
    height: 54px;
    line-height: 54px;
    margin-bottom: 10px;
    text-align: center;
    width: 54px;
}

.hero h1 {
    color: #ffffff;
    font-size: 23px;
    line-height: 1.4;
    margin: 0;
    text-align: center;
}

/* An announcement written in the editor (x-mail::rich) */

.rich {
    color: #3B4A44;
    font-size: 16px;
    line-height: 1.7;
}

.rich h2,
.rich h3 {
    font-size: 19px;
    margin: 14px 0 6px;
}

.rich h4 {
    color: #1F2A26;
    font-size: 17px;
    margin: 12px 0 4px;
}

.rich ul,
.rich ol {
    margin: 0 0 12px;
    padding-left: 24px;
}

.rich blockquote {
    border-radius: 10px;
    margin: 0 0 12px;
    padding: 10px 16px;
}

.break-all {
    word-break: break-all;
}



/* One colour family per kind of mail */
@foreach ($tones as $name => $c)

.tone-{{ $name }} .hero {
    background-color: {{ $c['main'] }};
    background-image: linear-gradient(135deg, {{ $c['main'] }}, {{ $c['deep'] }});
}

.tone-{{ $name }} .salam,
.tone-{{ $name }} .brand-name,
.tone-{{ $name }} .code-digits,
.tone-{{ $name }} .rich h2,
.tone-{{ $name }} .rich h3,
.tone-{{ $name }} .content-cell a {
    color: {{ $c['main'] }};
}

.tone-{{ $name }} .content-cell a.button-primary {
    background-color: {{ $c['main'] }};
    border-color: {{ $c['main'] }};
    color: #ffffff;
}

.tone-{{ $name }} .content-cell a.button-soft {
    background-color: {{ $c['soft'] }};
    border-color: {{ $c['soft'] }};
    border-style: solid;
    border-width: 9px 24px;
    color: {{ $c['main'] }};
    font-size: 15px;
}

.tone-{{ $name }} .panel-content,
.tone-{{ $name }} .rich blockquote {
    background-color: {{ $c['soft'] }};
}

.tone-{{ $name }} .code-box {
    background-color: {{ $c['soft'] }};
    border-color: {{ $c['main'] }};
}

.tone-{{ $name }} .details {
    background-color: {{ $c['soft'] }};
    border-color: {{ $c['edge'] }};
}

.tone-{{ $name }} .details-title {
    background-color: {{ $c['edge'] }};
    color: {{ $c['deep'] }};
}

.tone-{{ $name }} .status {
    background-color: {{ $c['main'] }};
}
@endforeach

.status {
    border-radius: 999px;
    color: #ffffff;
    display: inline-block;
    font-size: 14px;
    font-weight: bold;
    padding: 4px 14px;
}

/* The writer's own colours (HtmlSanitizer::TEXT_COLORS) */
@foreach (\App\Support\HtmlSanitizer::TEXT_COLORS as $name => $hex)

.rich .c-{{ $name }} {
    color: {{ $hex }};
}
@endforeach
