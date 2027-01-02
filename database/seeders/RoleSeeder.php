<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Permissions are grouped so the admin UI can render them by section.
     * Adding a role later (ustaz, editor) is data only — no schema change.
     */
    private const PERMISSIONS = [
        'students' => ['students.view', 'students.create', 'students.update', 'students.suspend', 'students.reset_password', ...self::STUDENT_PANEL],
        'points' => ['points.view', 'points.grant', 'points.deduct'],
        'catalog' => ['courses.manage', 'lessons.manage', 'books.manage', 'presence.manage'],
        'quizzes' => ['quizzes.view', 'quizzes.create', 'quizzes.update', 'quizzes.publish', 'quizzes.import'],
        'results' => ['results.view', 'results.adjust', 'results.regrade', 'results.release'],
        'content' => ['posts.manage', 'notices.manage', 'faqs.manage'],
        'messages' => ['messages.view'],
        'amol' => ['amol.view'],
        'feedback' => ['feedback.manage'],
        'system' => ['settings.manage', 'audit.view'],
        'site' => self::SITE,
    ];

    /**
     * Pages that were the super admin's alone until the ustaz got his own role (owner 2026-12-28). An ordinary admin does not
     * get them; the super admin can still give one to any role by hand.
     */
    private const SITE = ['staff.manage', 'enrollments.correct', 'payments.setup', 'appearance.manage', 'features.manage', 'mail_templates.manage', 'audio_storage.manage'];

    /** Into a student's panel (owner 2026-12-28): the ustaz's; an ordinary admin gets one only from the super admin's hand. */
    private const STUDENT_PANEL = ['students.view_as', 'students.login_as'];

    private const ROLE_PERMISSIONS = [
        Role::USTAZ => '*',
        Role::ADMIN => 'ordinary',   // everything but SITE and STUDENT_PANEL
        Role::STUDENT => [],
    ];

    public function run(): void
    {
        // Runs after every deploy: a role that exists keeps the label and permissions the super admin gave it. Only a
        // permission that is new in this release is added to the roles meant to have everything.
        $new = [];
        foreach (self::PERMISSIONS as $group => $names) {
            foreach ($names as $name) {
                $permission = Permission::query()->updateOrCreate(
                    ['name' => $name],
                    ['label' => $name, 'group' => $group],
                );
                if ($permission->wasRecentlyCreated) {
                    $new[] = $permission->getKey();
                }
            }
        }

        $roles = [
            Role::SUPER_ADMIN => 'সুপার অ্যাডমিন',
            Role::USTAZ => 'অ্যাডমিন (উস্তায)',
            Role::ADMIN => 'অ্যাডমিন',
            Role::STUDENT => 'শিক্ষার্থী',
        ];

        foreach ($roles as $name => $label) {
            $role = Role::query()->firstOrCreate(['name' => $name], ['label' => $label]);

            // super_admin bypasses permission checks in User::hasPermission(), so it
            // deliberately carries no explicit grants.
            $grants = self::ROLE_PERMISSIONS[$name] ?? null;

            if (is_string($grants)) {
                $role->permissions()->syncWithoutDetaching(Permission::query()
                    ->when($grants === 'ordinary', fn ($q) => $q->whereNotIn('name', [...self::SITE, ...self::STUDENT_PANEL]))
                    ->when(! $role->wasRecentlyCreated, fn ($q) => $q->whereIn('id', $new))->pluck('id'));
            } elseif (is_array($grants) && $role->wasRecentlyCreated) {
                $role->permissions()->sync($grants);
            }
        }
    }
}
