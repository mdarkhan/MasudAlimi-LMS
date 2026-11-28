{{-- Open / close / results / duplicate / delete for one form. Used on the list and the edit page. --}}
@php
    $state = $form->effectiveStatus();
    $hasResponses = ($form->responses_count ?? $form->responses()->count()) > 0;
@endphp
<div class="flex flex-wrap items-center gap-2">
    @if ($state === 'open')
        <form method="POST" action="{{ route('admin.feedback.status', $form) }}">
            @csrf @method('PUT')
            <input type="hidden" name="action" value="close">
            <x-ui.button type="submit" variant="secondary" size="sm">{{ __('feedback.close_now') }}</x-ui.button>
        </form>
    @else
        <form method="POST" action="{{ route('admin.feedback.status', $form) }}"
              data-confirm="{{ $state === 'draft' ? __('feedback.open_confirm') : __('feedback.reopen_confirm') }}">
            @csrf @method('PUT')
            <input type="hidden" name="action" value="open">
            <x-ui.button type="submit" size="sm"><x-ui.icon name="send" class="w-4 h-4" /> {{ $state === 'draft' ? __('feedback.open_now') : __('feedback.reopen') }}</x-ui.button>
        </form>
    @endif

    @if ($state !== 'draft' || $hasResponses)
        <x-ui.button :href="route('admin.feedback.results', $form)" variant="subtle" size="sm"><x-ui.icon name="results" class="w-4 h-4" /> {{ __('feedback.results') }}</x-ui.button>
    @endif

    @if ($form->slug && $state !== 'draft' && ($showEdit ?? true))
        <div x-data="{ copied: false }">
            <x-ui.button type="button" variant="subtle" size="sm" title="{{ urldecode($form->shareUrl()) }}"
                         @click="navigator.clipboard.writeText($el.title).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                <x-ui.icon name="share" class="w-4 h-4" /> <span x-text="copied ? @js(__('feedback.copied')) : @js(__('feedback.share_link'))"></span>
            </x-ui.button>
        </div>
    @endif

    @if ($showEdit ?? true)
        <x-ui.button :href="route('admin.feedback.edit', $form)" variant="ghost" size="sm"><x-ui.icon name="edit" class="w-4 h-4" /> {{ __('feedback.edit') }}</x-ui.button>
    @endif

    <form method="POST" action="{{ route('admin.feedback.duplicate', $form) }}">
        @csrf
        <x-ui.button type="submit" variant="ghost" size="sm" title="{{ __('feedback.duplicate_hint') }}"><x-ui.icon name="document" class="w-4 h-4" /> {{ __('feedback.duplicate') }}</x-ui.button>
    </form>

    <form method="POST" action="{{ route('admin.feedback.destroy', $form) }}"
          data-confirm="{{ $hasResponses ? __('feedback.delete_confirm_responses') : __('feedback.delete_confirm') }}">
        @csrf @method('DELETE')
        <button type="submit" class="inline-flex items-center gap-1.5 text-sm font-semibold px-3 py-1.5 rounded-xl text-rose-600 hover:bg-rose-500/10">
            <x-ui.icon name="trash" class="w-4 h-4" /> {{ __('feedback.delete') }}
        </button>
    </form>
</div>
