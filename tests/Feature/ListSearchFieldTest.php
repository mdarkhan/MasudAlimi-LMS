<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every list search has a button and the phone keyboard's search key (owner 2026-12-29). */
class ListSearchFieldTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_list_search_can_be_sent_from_a_phone(): void
    {
        \App\Models\Course::factory()->create(['is_published' => true]);   // the classes page has no search without a course
        $pages = [
            [$this->makeSuperAdmin(), ['admin.students.index', 'admin.search.index', 'admin.points.index', 'admin.points.bulk.form', 'admin.amol.index',
                'admin.quizzes.index', 'admin.posts.index', 'admin.results.index', 'admin.course-admission.create']],
            [$this->makeStudent(), ['student.lessons.index', 'student.exams.index']],
        ];
        foreach ($pages as [$user, $routes]) {
            foreach ($routes as $route) {
                $dom = new \DOMDocument;
                @$dom->loadHTML('<?xml encoding="UTF-8"?>'.$this->actingAs($user)->get(route($route, ['q' => 'রহিম']))->assertOk()->getContent());
                $x = new \DOMXPath($dom);
                $field = $x->query('//main//input[@name="q"][not(@type="hidden")]')->item(0);
                $this->assertNotNull($field, $route);
                $this->assertSame('search', $field->getAttribute('enterkeyhint'), $route);
                $this->assertSame('রহিম', $field->getAttribute('value'), $route);
                $id = $field->getAttribute('form');
                $buttons = $id ? $x->query('//button[@type="submit"][@form="'.$id.'"]') : $x->query('ancestor::form[1]//button[@type="submit"]', $field);
                $this->assertGreaterThan(0, $buttons->length, $route);
            }
        }
    }
}
