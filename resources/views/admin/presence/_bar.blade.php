{{-- A share on a slim bar, red under half. $percent (0–100 or null) --}}
<span class="block h-2 overflow-hidden rounded-full bg-line/70" aria-hidden="true"><span class="block h-full rounded-full {{ ($percent ?? 0) < 50 ? 'bg-rose-500' : 'bg-emerald-500' }}" style="width: {{ (int) $percent }}%"></span></span>
