<?php

namespace App\Support;

use App\Models\Course;
use Illuminate\Support\Collection;

/** A long list split into one folder per course, in the one course order (owner 2027-01-02); what has no course comes last. */
final class CourseFolds
{
    /**
     * @template T
     *
     * @param  iterable<T>  $items
     * @param  \Closure(T): ?Course  $course
     * @return Collection<int, array{course: ?Course, items: Collection<int, T>}>
     */
    public static function of(iterable $items, \Closure $course): Collection
    {
        return collect($items)
            ->groupBy(fn ($item) => $course($item)?->id ?? 0)
            ->map(fn (Collection $group) => ['course' => $course($group->first()), 'items' => $group->values()])
            ->sortBy(fn (array $fold) => $fold['course']?->place() ?? '9')
            ->values();
    }
}
