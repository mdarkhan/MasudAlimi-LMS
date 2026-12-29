<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
/* The site's Bengali face. Clients that allow web fonts (Apple Mail, iOS, Outlook for Mac, Thunderbird,
   Samsung) use it; Gmail ignores it and uses the reader's Bengali system font. size-adjust mirrors the
   site (Kalpurush's glyphs sit small in their em-box — see CLAUDE.md). */
@font-face {
font-family: 'Kalpurush';
src: url('{{ rtrim(config('app.url'), '/') }}/fonts/kalpurush.woff2') format('woff2');
font-weight: normal;
font-style: normal;
font-display: swap;
size-adjust: 112%;
}

@media only screen and (max-width: 620px) {
.inner-body, .footer {
width: 100% !important;
}
.content-cell {
padding: 18px 18px 20px !important;
}
.code-digits {
font-size: 32px !important;
letter-spacing: 8px !important;
}
}

@media only screen and (max-width: 500px) {
.button {
width: 100% !important;
text-align: center !important;
}
}
</style>
{!! $head ?? '' !!}
</head>
<body>
@isset($preheader)
<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;">{{ $preheader }}</div>
@endisset

<table class="wrapper tone-{{ $tone ?? 'green' }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="580" cellpadding="0" cellspacing="0" role="presentation">
@isset($hero)
<tr>
<td class="hero">
{!! $hero !!}
</td>
</tr>
@endisset
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
