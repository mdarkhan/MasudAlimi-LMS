<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The way out of an error page (owner 2026-12-29): the dashboard when signed in, the homepage otherwise. */
class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    /** An address that matches no route, and one that matches a route but finds nothing. */
    private const MISSING = ['/no-such-page', '/course/no-such-course'];

    public function test_a_guest_is_offered_the_homepage(): void
    {
        foreach (self::MISSING as $url) {
            $this->get($url)->assertNotFound()->assertSee(__('errors.home'))->assertDontSee(__('errors.dashboard'));
        }
    }

    public function test_a_signed_in_person_is_offered_their_own_dashboard(): void
    {
        foreach ([[$this->makeStudent(), 'student.dashboard'], [$this->makeAdmin(), 'admin.dashboard']] as [$user, $route]) {
            foreach (self::MISSING as $url) {
                $this->actingAs($user)->get($url)->assertNotFound()
                    ->assertSee('href="'.route($route).'"', false)
                    ->assertSee(__('errors.dashboard'))->assertDontSee(__('errors.home'));
            }
        }
    }

    public function test_the_session_is_open_on_an_unknown_address(): void
    {
        // actingAs() alone would pass without a session; the route list proves the web middleware runs.
        $fallback = collect(app('router')->getRoutes()->getRoutes())->first(fn ($route) => $route->isFallback);

        $this->assertNotNull($fallback);
        $this->assertContains('web', $fallback->gatherMiddleware());
    }

    public function test_a_form_sent_to_an_unknown_address_is_not_found_but_a_wrong_method_is_still_refused(): void
    {
        $this->post('/no-such-page')->assertNotFound();
        $this->put('/no-such-page')->assertNotFound();
        $this->delete('/zakat-calculator')->assertStatus(405);
    }
}
