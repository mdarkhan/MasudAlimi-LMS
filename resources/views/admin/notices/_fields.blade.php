{{-- Notice form fields, shared by "add" and each notice's edit form. $n = the Notice (null when adding). --}}
@php
    $n ??= null;
    $fid = 'notice-'.($n?->id ?? 'new').'-';   // the form repeats on the page: every field needs its own id
    $dt = fn ($d) => $d?->format('Y-m-d\TH:i');
    $val = fn ($field, $default = null) => $n ? $n->{$field} : old($field, $default);
@endphp
<div class="grid gap-3 sm:grid-cols-[1fr_12rem]">
    <x-ui.field :label="__('notices.title')" name="title" :for="$fid.'title'" :hint="__('notices.title_hint')">
        <x-ui.input name="title" :id="$fid.'title'" maxlength="150" :value="$val('title')" />
    </x-ui.field>
    <x-ui.field :label="__('notices.tone')" name="tone" :for="$fid.'tone'">
        <x-ui.select name="tone" :id="$fid.'tone'">
            @foreach (\App\Models\Notice::TONES as $t)
                <option value="{{ $t }}" @selected($val('tone', 'announcement') === $t)>{{ __('notices.tone_'.$t) }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.field>
</div>
<x-ui.field :label="__('notices.body')" name="body" :for="$fid.'body'" :required="true" :hint="__('notices.body_hint')">
    <x-ui.textarea name="body" :id="$fid.'body'" rows="{{ $n ? 4 : 5 }}" maxlength="3000" required>{{ $val('body') }}</x-ui.textarea>
</x-ui.field>
<div class="grid gap-3 sm:grid-cols-2">
    <x-ui.field :label="__('notices.link_url')" name="link_url" :for="$fid.'link_url'" :hint="__('notices.link_url_hint')">
        <x-ui.input name="link_url" :id="$fid.'link_url'" dir="ltr" maxlength="500" :value="$val('link_url')" />
    </x-ui.field>
    <x-ui.field :label="__('notices.link_label')" name="link_label" :for="$fid.'link_label'">
        <x-ui.input name="link_label" :id="$fid.'link_label'" maxlength="60" :value="$val('link_label')" placeholder="{{ __('notices.link_label_ph') }}" />
    </x-ui.field>
</div>
<fieldset>
    <legend class="text-sm font-medium text-ink mb-1.5">{{ __('notices.where') }}</legend>
    <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
        <label class="flex items-center gap-2"><input type="checkbox" name="show_card" value="1" @checked($val('show_card', true)) class="rounded border-line text-brand"> {{ __('notices.show_card') }}</label>
        <label class="flex items-center gap-2"><input type="checkbox" name="show_ticker" value="1" @checked($val('show_ticker', false)) class="rounded border-line text-brand"> {{ __('notices.show_ticker') }}</label>
    </div>
</fieldset>
<div class="grid sm:grid-cols-4 gap-3">
    <x-ui.field :label="__('notices.audience')" name="audience" :for="$fid.'audience'">
        <x-ui.select name="audience" :id="$fid.'audience'">
            @foreach (['all', 'public', 'students'] as $a)<option value="{{ $a }}" @selected($val('audience', 'all') === $a)>{{ __('notices.audience_'.$a) }}</option>@endforeach
        </x-ui.select>
    </x-ui.field>
    <x-ui.field :label="__('notices.priority')" name="priority" :for="$fid.'priority'">
        <x-ui.input type="number" name="priority" :id="$fid.'priority'" :value="$val('priority', 0)" />
    </x-ui.field>
    <x-ui.field :label="__('notices.starts_at')" name="starts_at" :for="$fid.'starts_at'">
        <x-ui.input type="datetime-local" name="starts_at" :id="$fid.'starts_at'" :value="$n ? $dt($n->starts_at) : old('starts_at')" />
    </x-ui.field>
    <x-ui.field :label="__('notices.ends_at')" name="ends_at" :for="$fid.'ends_at'">
        <x-ui.input type="datetime-local" name="ends_at" :id="$fid.'ends_at'" :value="$n ? $dt($n->ends_at) : old('ends_at')" />
    </x-ui.field>
</div>
<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($n ? $n->is_active : true) class="rounded border-line text-brand"> {{ __('notices.active') }}</label>
