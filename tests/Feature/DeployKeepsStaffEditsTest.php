<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Permission;
use App\Models\PostCategory;
use App\Models\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** scripts/post-deploy.sh seeds the live site on every deploy: a second run must change nothing staff did. */
class DeployKeepsStaffEditsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.uploads_disk'));
        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_first_run_fills_an_empty_site(): void
    {
        $this->assertSame(4, Course::query()->count());
        $this->assertSame(42, Lesson::query()->count());
        $this->assertSame(8, PostCategory::query()->count());
        $this->assertSame(10, Book::query()->count());
        $names = fn (string $role) => Role::query()->where('name', $role)->firstOrFail()->permissions()->pluck('name');
        $this->assertSame(Permission::query()->count(), $names(Role::USTAZ)->count());
        $this->assertEqualsCanonicalizing(
            ['staff.manage', 'enrollments.correct', 'payments.setup', 'appearance.manage', 'features.manage', 'mail_templates.manage', 'audio_storage.manage', 'students.view_as', 'students.login_as'],
            $names(Role::USTAZ)->diff($names(Role::ADMIN))->values()->all());
    }

    public function test_edited_classes_and_courses_survive_a_deploy(): void
    {
        $edit = ['title' => 'নতুন শিরোনাম', 'description' => 'নতুন', 'media_provider' => 'none', 'media_url' => null, 'is_published' => false, 'sort_order' => 99];
        $lesson = Lesson::query()->where('slug', 'seerat-1')->firstOrFail();
        $lesson->forceFill($edit)->save();
        $lesson->resources()->create(['label' => 'নতুন বই', 'kind' => 'book', 'sort_order' => 9]);
        $resources = $lesson->resources()->orderBy('id')->pluck('id')->all();
        Course::query()->where('slug', 'seerat')->firstOrFail()->forceFill(['title' => 'সীরাত কোর্স', 'is_published' => false, 'sort_order' => 7])->save();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('lessons', ['id' => $lesson->id] + $edit);
        $this->assertSame($resources, $lesson->resources()->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas('courses', ['slug' => 'seerat', 'title' => 'সীরাত কোর্স', 'is_published' => false, 'sort_order' => 7]);
    }

    public function test_deleted_content_does_not_come_back(): void
    {
        Lesson::query()->where('slug', 'seerat-1')->firstOrFail()->delete();
        PostCategory::query()->firstOrFail()->delete();
        Book::query()->firstOrFail()->delete();

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(41, Lesson::query()->count());
        $this->assertSame(7, PostCategory::query()->count());
        $this->assertSame(9, Book::query()->count());
    }

    public function test_an_edited_category_survives_a_deploy(): void
    {
        $category = PostCategory::query()->firstOrFail();
        $category->forceFill(['name' => 'নতুন নাম', 'is_active' => false, 'sort_order' => 50])->save();

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('post_categories', ['id' => $category->id, 'name' => 'নতুন নাম', 'is_active' => false, 'sort_order' => 50]);
    }

    public function test_a_permission_taken_from_admins_stays_taken_but_a_new_one_is_granted(): void
    {
        $admin = Role::query()->where('name', Role::ADMIN)->firstOrFail();
        $admin->forceFill(['label' => 'সহকারী'])->save();
        $admin->permissions()->detach(Permission::query()->where('name', 'messages.view')->value('id'));
        // As if the next release brought this permission for the first time.
        Permission::query()->where('name', 'feedback.manage')->firstOrFail()->delete();

        $this->seed(DatabaseSeeder::class);

        $names = $admin->fresh()->permissions()->pluck('name');
        $this->assertFalse($names->contains('messages.view'));
        $this->assertTrue($names->contains('feedback.manage'));
        $this->assertSame('সহকারী', $admin->fresh()->label);
    }
}
