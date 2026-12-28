{{-- The sound as a moving row of bars (live-level.js); the ref is the player's or the studio's. Decorative. --}}
<div x-ref="wave" class="live-wave" aria-hidden="true" {!! $attrs ?? '' !!}>@for ($i = 0; $i < 32; $i++)<span></span>@endfor</div>
