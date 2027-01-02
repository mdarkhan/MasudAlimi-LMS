<x-layout.student :title="__('nav.courses')" :heading="__('nav.courses')">
    @error('course')<x-ui.alert type="error" class="mb-6">{{ $message }}</x-ui.alert>@enderror
    @if ($panelCourses->isEmpty())
        <x-ui.card><x-ui.empty :title="__('courses.no_courses_admin')" /></x-ui.card>
    @endif
    @include('student.courses._enrollment')
</x-layout.student>
