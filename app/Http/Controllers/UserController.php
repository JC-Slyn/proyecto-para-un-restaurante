<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    /**
     * Consulta: filtra usuarios y carga los roles disponibles.
     */
    public function index(Request $request): View
    {
        $search = trim($request->string('buscar')->toString());
        $status = $request->string('estado')->toString();
        $roleId = $request->integer('rol');
        $administrator = $request->user();
        $roles = Role::where('estado', true)->orderBy('nombre')->get();
        $editingUser = null;
        if ($request->filled('editar')) {
            $editingUser = User::with('role')->findOrFail($request->integer('editar'));
            abort_unless($administrator->canManageStaffAccount($editingUser), 403);
        }

        $users = User::query()
            ->with('role')
            ->when(
                $search !== '',
                fn($query) => $query->where(
                    fn($userQuery) => $userQuery
                        ->where('nombre', 'like', "%{$search}%")
                        ->orWhere('correo', 'like', "%{$search}%"),
                ),
            )
            ->when(
                in_array($status, ['activos', 'inactivos'], true),
                fn($query) => $query->where('estado', $status === 'activos'),
            )
            ->when($roleId > 0, fn($query) => $query->where('id_rol', $roleId))
            ->orderBy('nombre')
            ->paginate(8)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'usersWithoutActivity' => $this->accountsWithoutActivity()
                ->whereKey($users->getCollection()->modelKeys())
                ->pluck('id_usuario'),
            'filterRoles' => $roles,
            'roles' => $administrator->isPrincipalAdministrator()
                ? $roles
                : $roles->where('nombre', '!=', 'Administrador'),
            'editingUser' => $editingUser,
            'search' => $search,
            'status' => $status,
            'roleId' => $roleId,
            'totalUsers' => User::count(),
            'activeUsers' => User::where('estado', true)->count(),
            'kitchenUsers' => User::whereHas(
                'role',
                fn($query) => $query->where('nombre', 'Cocina'),
            )->count(),
        ]);
    }

    /**
     * Registro: crea una cuenta con los datos y el rol validados.
     */
    public function store(Request $request): RedirectResponse
    {
        return $this->manageAccount($request, null, function (User $administrator) use ($request) {
            User::create($this->validatedData($request, $administrator));

            return redirect()->route('users.index')->with('success', 'El usuario fue creado correctamente.');
        });
    }

    /**
     * Edición: protege la cuenta propia y conserva la contraseña si no se reemplaza.
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        return $this->manageAccount($request, $user, function (User $administrator, User $target) use (
            $request,
        ) {
            $data = $this->validatedData($request, $administrator, $target);
            if (blank($data['password'] ?? null)) {
                unset($data['password']);
            }
            $target->update($data);

            return redirect()
                ->route('users.index')
                ->with('success', 'El usuario fue actualizado correctamente.');
        });
    }

    /**
     * Eliminación: protege la cuenta propia y las cuentas con actividad registrada.
     */
    public function destroy(Request $request, User $user): RedirectResponse
    {
        return $this->manageAccount($request, $user, function (User $administrator, User $target) {
            if ($administrator->is($target)) {
                return back()->withErrors(['user' => 'No puedes eliminar tu propia cuenta.']);
            }
            if (!$this->accountsWithoutActivity()->whereKey($target->getKey())->exists()) {
                return back()->withErrors([
                    'user' =>
                        'El usuario tiene actividad registrada. Puedes desactivarlo, pero no eliminarlo.',
                ]);
            }
            $target->delete();

            return redirect()
                ->route('users.index')
                ->with('success', 'El usuario fue eliminado correctamente.');
        });
    }

    /** El historial comprende pedidos archivados, asignaciones de cocina y cambios de estado. */
    private function accountsWithoutActivity(): Builder
    {
        return User::query()
            ->whereDoesntHave('pedidos', fn($query) => $query->withTrashed())
            ->doesntHave('ordenesCocina')
            ->doesntHave('historialOrdenes');
    }

    /** Comprueba los permisos vigentes y evita cambios de rol simultáneos durante la operación. */
    private function manageAccount(Request $request, ?User $target, Closure $operation): RedirectResponse
    {
        return DB::transaction(function () use ($request, $target, $operation) {
            $actorId = $request->user()->getKey();
            $ids = $target ? [$actorId, $target->getKey()] : [$actorId];
            $accounts = User::with('role')->whereKey($ids)->orderBy('id_usuario')->lockForUpdate()->get();
            $administrator = $accounts->find($actorId);
            abort_unless($administrator?->isAdministrator(), 403);
            if ($target) {
                $target = $accounts->findOrFail($target->getKey());
                abort_unless($administrator->canManageStaffAccount($target), 403);
            }

            return $operation($administrator, $target);
        }, 3);
    }

    /**
     * Validación: normaliza correo y nombre y comprueba rol, contraseña y estado.
     *
     * @return array{nombre: string, correo: string, id_rol: int, password?: string|null, estado: bool}
     */
    private function validatedData(Request $request, User $administrator, ?User $user = null): array
    {
        $request->merge([
            'nombre' => trim($request->string('nombre')->toString()),
            'correo' => strtolower(trim($request->string('correo')->toString())),
            'estado' => $request->boolean('estado'),
        ]);

        $editingSelf = $administrator->is($user);
        $allowedRole = Rule::exists('roles', 'id')->where('estado', true);
        if (!$editingSelf && !$administrator->isPrincipalAdministrator()) {
            $allowedRole->whereNot('nombre', 'Administrador');
        }
        $data = $request->validate(
            [
                'nombre' => ['required', 'string', 'max:100'],
                'correo' => [
                    'required',
                    'email',
                    'max:150',
                    Rule::unique('usuarios', 'correo')->ignore($user),
                ],
                'id_rol' => ['required', 'integer', $allowedRole],
                'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::min(8)],
                'estado' => ['required', 'boolean'],
            ],
            ['id_rol.exists' => 'Selecciona un rol que puedas asignar a esta cuenta.'],
        );

        if ($editingSelf && !$data['estado']) {
            throw ValidationException::withMessages(['estado' => 'No puedes desactivar tu propia cuenta.']);
        }
        if ($editingSelf && (int) $data['id_rol'] !== (int) $user->id_rol) {
            throw ValidationException::withMessages(['id_rol' => 'No puedes cambiar tu propio rol.']);
        }
        return $data;
    }
}
