@props(['name' => null])
<p class="salam">আসসালামু আলাইকুম ওয়া রাহমাতুল্লাহ,</p>
@if (filled($name))
<p class="greeting">{{ $name }}</p>
@endif
