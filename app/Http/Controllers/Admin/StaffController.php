<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffStoreRequest;
use App\Http\Requests\Admin\StaffUpdateRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\PerPage;
use App\Support\TableSort;
use App\Support\TemporaryPassword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin/staff account management (perm:staff.manage — the super admin and the ustaz, owner 2026-12-28). Everyone listed is
 * seen by both, but only a super admin may change a super admin's or the ustaz's account, or give those roles
 * (User::mayManageStaff, assignableRoles): nobody can lift themselves up from here.
 */
class StaffController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $sort = TableSort::from($request, ['name', 'email', 'role', 'status'], 'name');
        $staff = $sort->paginate(User::query()->staff()->with('roles')->orderBy('name')->get(), [
            'name' => fn ($u) => $u->name,
            'email' => fn ($u) => $u->email,
            'role' => fn ($u) => $u->roles->pluck('label')->implode(', '),
            'status' => fn ($u) => $u->status,
        ], $request, PerPage::resolve($request));

        return view('admin.staff.index', compact('staff', 'sort'));
    }

    public function create(Request $request): View
    {
        return view('admin.staff.create', [
            'roles' => self::assignableRoles($request->user())->get(),
        ]);
    }

    public function store(StaffStoreRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $temp = TemporaryPassword::generate();

        $staff = DB::transaction(function () use ($data, $temp) {
            $staff = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($temp),
                'status' => User::STATUS_ACTIVE,
                'force_password_change' => true,
            ]);

            $role = Role::query()->findOrFail($data['role_id']);
            $staff->assignRole($role->name);

            return $staff;
        });

        $this->audit->log('staff.created', $staff, after: [
            'name' => $staff->name, 'email' => $staff->email, 'role' => $staff->roles->pluck('name')->all(),
        ]);

        return redirect()->route('admin.staff.index')
            ->with('success', 'স্টাফ অ্যাকাউন্ট তৈরি করা হয়েছে।')
            ->with('temp_password', $temp);
    }

    public function edit(Request $request, User $staff): View
    {
        $this->ensureMayManage($request, $staff);

        return view('admin.staff.edit', [
            'staff' => $staff,
            'roles' => self::assignableRoles($request->user(), $staff)->get(),
            'currentRoleId' => $staff->roles->first()?->id,
        ]);
    }

    public function update(StaffUpdateRequest $request, User $staff): RedirectResponse
    {
        $this->ensureMayManage($request, $staff);

        $data = $request->validated();
        $isSelf = $staff->id === $request->user()->id;
        $currentRoleId = $staff->roles->first()?->id;

        if ($isSelf && (int) $data['role_id'] !== $currentRoleId) {
            throw ValidationException::withMessages(['role_id' => 'আপনি নিজের রোল পরিবর্তন করতে পারবেন না।']);
        }

        $newRole = Role::query()->findOrFail($data['role_id']);

        $before = $staff->only(['name', 'email']);

        DB::transaction(function () use ($staff, $data, $newRole) {
            $staff->fill(['name' => $data['name'], 'email' => $data['email']])->save();
            $staff->roles()->sync([$newRole->id]);
            $staff->unsetRelation('roles');
        });

        $this->audit->log('staff.updated', $staff,
            before: $before,
            after: ['name' => $staff->name, 'email' => $staff->email, 'role' => $newRole->name],
        );

        return redirect()->route('admin.staff.index')->with('success', 'স্টাফের তথ্য আপডেট করা হয়েছে।');
    }

    public function updateStatus(Request $request, User $staff): RedirectResponse
    {
        $this->ensureMayManage($request, $staff);

        $data = $request->validate([
            'status' => ['required', Rule::in([User::STATUS_ACTIVE, User::STATUS_SUSPENDED, User::STATUS_ARCHIVED])],
        ]);

        if ($staff->id === $request->user()->id) {
            throw ValidationException::withMessages(['status' => 'আপনি নিজের অ্যাকাউন্টের স্ট্যাটাস পরিবর্তন করতে পারবেন না।']);
        }

        $before = $staff->status;
        $staff->forceFill(['status' => $data['status']])->save();

        if ($data['status'] !== User::STATUS_ACTIVE) {
            DB::table('sessions')->where('user_id', $staff->id)->delete();
            $staff->rotateRememberToken();
        }

        $this->audit->log('staff.status_changed', $staff,
            before: ['status' => $before],
            after: ['status' => $staff->status],
        );

        return back()->with('success', 'স্টাফের স্ট্যাটাস পরিবর্তন করা হয়েছে।');
    }

    public function resetPassword(Request $request, User $staff): RedirectResponse
    {
        $this->ensureMayManage($request, $staff);

        $temp = TemporaryPassword::generate();

        $staff->forceFill([
            'password' => Hash::make($temp),
            'force_password_change' => true,
        ])->save();

        DB::table('sessions')->where('user_id', $staff->id)->delete();
        $staff->rotateRememberToken();

        $this->audit->log('staff.password_reset', $staff);

        return back()
            ->with('success', 'নতুন অস্থায়ী পাসওয়ার্ড তৈরি করা হয়েছে। এটি স্টাফকে জানিয়ে দিন।')
            ->with('temp_password', $temp);
    }

    /**
     * The roles this person may give; an account being edited keeps the one it has.
     *
     * @return Builder<Role>
     */
    public static function assignableRoles(User $by, ?User $staff = null): Builder
    {
        return Role::query()->where('name', '!=', Role::STUDENT)->orderBy('label')
            ->unless($by->hasRole(Role::SUPER_ADMIN), fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->whereNotIn('name', Role::GUARDED)->orWhereIn('id', $staff?->roles->modelKeys() ?? [])));
    }

    private function ensureMayManage(Request $request, User $staff): void
    {
        abort_if($staff->isStudent(), 404);
        abort_unless($request->user()->mayManageStaff($staff), 403, __('staff.not_yours'));
    }
}
