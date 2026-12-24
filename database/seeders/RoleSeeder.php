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
        'students' => ['students.view', 'students.create', 'students.update', 'students.suspend', 'students.reset_password'],
        'points' => ['points.view', 'points.grant', 'points.deduct'],
        'catalog' => ['courses.manage', 'lessons.manage', 'books.manage'],
        'quizzes' => ['quizzes.view', 'quizzes.create', 'quizzes.update', 'quizzes.publish', 'quizzes.import'],
        'results' => ['results.view', 'results.adjust', 'results.regrade', 'results.release'],
        'content' => ['posts.manage', 'notices.manage', 'faqs.manage'],
        'messages' => ['messages.view'],
        'amol' => ['amol.view'],
        'feedback' => ['feedback.manage'],
        'system' => ['settings.manage', 'audit.view'],
    ];

    private const ROLE_PERMISSIONS = [
        Role::ADMIN => '*',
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
            Role::ADMIN => 'অ্যাডমিন',
            Role::STUDENT => 'শিক্ষার্থী',
        ];

        foreach ($roles as $name => $label) {
            $role = Role::query()->firstOrCreate(['name' => $name], ['label' => $label]);

            // super_admin bypasses permission checks in User::hasPermission(), so it
            // deliberately carries no explicit grants.
            $grants = self::ROLE_PERMISSIONS[$name] ?? null;

            if ($grants === '*') {
                $role->permissions()->syncWithoutDetaching($role->wasRecentlyCreated ? Permission::query()->pluck('id') : $new);
            } elseif (is_array($grants) && $role->wasRecentlyCreated) {
                $role->permissions()->sync($grants);
            }
        }
    }
}
