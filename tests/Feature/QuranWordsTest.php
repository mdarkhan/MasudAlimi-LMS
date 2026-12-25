<?php

namespace Tests\Feature;

use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Word by word in the Quran reader (owner 2026-12-25): Quran Foundation API through our server, old api.quran.com without keys. */
class QuranWordsTest extends TestCase
{
    use RefreshDatabase;

    private function verses(): array
    {
        return ['verses' => [[
            'verse_key' => '1:1',
            'words' => [
                ['char_type_name' => 'word', 'text_uthmani' => 'بِسْمِ', 'text_indopak' => 'بِسۡمِ', 'text_uthmani_tajweed' => 'بِسْمِ',
                    'translation' => ['text' => 'নামে'], 'transliteration' => ['text' => "bis'mi"]],
                ['char_type_name' => 'end', 'text_uthmani' => '١', 'translation' => ['text' => '(১)']],
            ],
        ]]];
    }

    private function keys(): void
    {
        app(SettingService::class)->set(['quran_api_client_id' => 'abc-123', 'quran_api_client_secret' => 's3cret']);
    }

    public function test_without_keys_the_route_is_404_and_the_page_uses_the_old_api(): void
    {
        $this->getJson(route('quran.words', 1))->assertNotFound();
        $this->get(route('quran.show', 1))->assertOk()->assertSee('\\u0022words\\u0022:{\\u0022url\\u0022:null}', false);
    }

    public function test_with_keys_the_server_fetches_and_passes_only_the_words_on(): void
    {
        $this->keys();
        Http::fake([
            'oauth2.quran.foundation/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'apis.quran.foundation/*' => Http::response($this->verses()),
        ]);

        $this->get(route('quran.show', 1))->assertOk()->assertSee('\\u0022words\\u0022:{\\u0022url\\u0022:\\u0022http', false);
        $this->getJson(route('quran.words', 1).'?lang=bn')->assertOk()
            ->assertHeader('Cache-Control', 'max-age=86400, private')
            ->assertExactJson(['verses' => [['k' => '1:1', 'w' => [['u' => 'بِسْمِ', 'i' => 'بِسۡمِ', 'j' => 'بِسْمِ', 'm' => 'নামে', 't' => "bis'mi"]]]]]);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/content/api/v4/verses/by_chapter/1')
            && $r->hasHeader('x-auth-token', 'tok') && $r->hasHeader('x-client-id', 'abc-123') && str_contains($r->url(), 'language=bn'));

        // The token is reused, not asked for again.
        $this->getJson(route('quran.words', 1))->assertOk();
        Http::assertSentCount(3);
    }

    public function test_an_upstream_failure_is_a_502_so_the_browser_falls_back(): void
    {
        $this->keys();
        Http::fake([
            'oauth2.quran.foundation/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            'apis.quran.foundation/*' => Http::response('down', 503),
        ]);

        $this->getJson(route('quran.words', 2))->assertStatus(502);
        $this->getJson(route('quran.words', 115))->assertNotFound();
    }

    public function test_the_switch_turns_it_off(): void
    {
        app(SettingService::class)->set(['feature_quran_words' => false]);
        $this->keys();

        $this->getJson(route('quran.words', 1))->assertNotFound();
        $this->get(route('quran.show', 1))->assertOk()->assertSee('\\u0022words\\u0022:null', false);
    }

    public function test_super_admin_saves_keys_only_when_they_work(): void
    {
        $admin = $this->makeSuperAdmin();
        Http::fake(['oauth2.quran.foundation/*' => Http::sequence()
            ->push(['error' => 'invalid_client'], 401)
            ->push(['access_token' => 'tok', 'expires_in' => 3600])]);

        $this->actingAs($admin)->put(route('admin.developer.quran-api'), ['quran_api_client_id' => 'abc', 'quran_api_client_secret' => 'bad'])
            ->assertSessionHasErrors('quran_api_client_id');
        $this->assertSame('', app(SettingService::class)->get('quran_api_client_id'));

        $this->actingAs($admin)->put(route('admin.developer.quran-api'), ['quran_api_client_id' => 'abc', 'quran_api_client_secret' => 'good'])
            ->assertSessionHasNoErrors();
        $this->assertSame('abc', app(SettingService::class)->get('quran_api_client_id'));
        $this->assertSame('good', app(SettingService::class)->get('quran_api_client_secret'));
        $this->assertDatabaseMissing('settings', ['value' => 'good']);   // stored encrypted
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.quran_api_updated']);

        $this->actingAs($admin)->get(route('admin.developer.edit'))->assertOk()->assertSee(__('developer.quran_on'))->assertDontSee('good');

        $this->actingAs($admin)->put(route('admin.developer.quran-api'), ['remove' => 1])->assertSessionHasNoErrors();
        $this->assertSame('', app(SettingService::class)->get('quran_api_client_secret'));
    }

    public function test_staff_below_super_admin_cannot_set_keys(): void
    {
        $this->actingAs($this->makeAdmin())->put(route('admin.developer.quran-api'), ['quran_api_client_id' => 'x', 'quran_api_client_secret' => 'y'])
            ->assertForbidden();
    }
}
