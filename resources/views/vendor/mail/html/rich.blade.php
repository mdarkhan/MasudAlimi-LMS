@props(['html' => ''])
<div class="rich">{!! \App\Support\RichText::forMail($html) !!}</div>
