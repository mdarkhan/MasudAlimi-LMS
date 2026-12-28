{{-- One post's actions: at the end of the row on wide screens, under the title on phones. --}}
<a href="{{ route('admin.posts.preview', $post) }}" target="_blank" class="row-action">{{ __('posts.preview') }}</a>
<a href="{{ route('admin.posts.edit', $post) }}" class="row-action is-main">{{ __('posts.edit') }}</a>
@if ($post->status !== 'published')
    <form method="POST" action="{{ route('admin.posts.publish', $post) }}">@csrf<button class="row-action is-main">{{ __('posts.publish') }}</button></form>
@else
    <form method="POST" action="{{ route('admin.posts.archive', $post) }}">@csrf<button class="row-action">{{ __('posts.archive') }}</button></form>
@endif
