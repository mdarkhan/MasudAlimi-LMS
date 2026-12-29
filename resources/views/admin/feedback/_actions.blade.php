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

    @if ($showEdit ?? true)
        {{-- On a list card: the two steps used every day are buttons, the rest is in the "⋯" menu (owner 2026-12-29). --}}
        <div class="ms-auto" x-data="popMenu">
            <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open.toString()" aria-haspopup="menu"
                    class="press size-9 grid place-items-center rounded-full text-muted hover:text-ink hover:bg-ink/5" :class="open && 'bg-ink/5 text-ink'" aria-label="{{ __('ui.actions') }}: {{ $form->title }}">
                <x-ui.icon name="more" class="w-5 h-5" />
            </button>
            <div x-ref="panel" x-show="open" x-cloak :style="style" @click.outside="close()" role="menu"
                 x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
                 x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
                 class="glass-panel menu-panel w-56 text-left">
                <a href="{{ route('admin.feedback.edit', $form) }}" class="menu-item" role="menuitem"><x-ui.icon name="edit" />{{ __('feedback.edit') }}</a>
                @if ($form->slug && $state !== 'draft')
                    <button type="button" class="menu-item" role="menuitem" x-data="{ copied: false }" data-link="{{ urldecode($form->shareUrl()) }}"
                            @click="navigator.clipboard.writeText($el.dataset.link).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                        <x-ui.icon name="share" /><span x-text="copied ? @js(__('feedback.copied')) : @js(__('feedback.share_link'))"></span>
                    </button>
                @endif
                <form method="POST" action="{{ route('admin.feedback.duplicate', $form) }}">
                    @csrf
                    <button class="menu-item" role="menuitem" title="{{ __('feedback.duplicate_hint') }}"><x-ui.icon name="document" />{{ __('feedback.duplicate') }}</button>
                </form>
                <div class="menu-sep"></div>
                <form method="POST" action="{{ route('admin.feedback.destroy', $form) }}"
                      data-confirm="{{ $hasResponses ? __('feedback.delete_confirm_responses') : __('feedback.delete_confirm') }}">
                    @csrf @method('DELETE')
                    <button class="menu-item is-danger" role="menuitem"><x-ui.icon name="trash" />{{ __('feedback.delete') }}</button>
                </form>
            </div>
        </div>
    @else
        <form method="POST" action="{{ route('admin.feedback.duplicate', $form) }}">
            @csrf
            <x-ui.button type="submit" variant="ghost" size="sm" title="{{ __('feedback.duplicate_hint') }}"><x-ui.icon name="document" class="w-4 h-4" /> {{ __('feedback.duplicate') }}</x-ui.button>
        </form>

        <form method="POST" action="{{ route('admin.feedback.destroy', $form) }}"
              data-confirm="{{ $hasResponses ? __('feedback.delete_confirm_responses') : __('feedback.delete_confirm') }}">
            @csrf @method('DELETE')
            <x-ui.button type="submit" size="sm" variant="danger-outline">
                <x-ui.icon name="trash" class="w-4 h-4" /> {{ __('feedback.delete') }}
            </x-ui.button>
        </form>
    @endif
</div>
