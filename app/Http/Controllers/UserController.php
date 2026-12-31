<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Rol;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    // =========================
    // Mostrar todos los usuarios (excepto los eliminados)
    // =========================
public function index(Request $request)
{
    $this->authorize('viewAny', User::class);

    $buscar = $request->input('buscar');

    $usuarios = User::with('rol')
        ->when($buscar, function($query, $buscar) {
            $query->where('name', 'like', "%{$buscar}%")
                  ->orWhere('email', 'like', "%{$buscar}%");
        })
        ->orderBy('id', 'desc')
        ->paginate(20)
        ->withQueryString();

    return view('users.index', compact('usuarios'));
}


    // =========================
    // Mostrar formulario para crear
    // =========================
        public function create()
        {
            $this->authorize('create', User::class);

            $roles = Rol::all(); // Trae todos los roles desde la tabla 'rols' o 'roles'
            return view('users.create', compact('roles'));
        }


    // =========================
    // Guardar nuevo usuario
    // =========================
    public function store(Request $request)
    {
        $this->authorize('create', User::class);

        $request->validate([
            'name'     => 'required|string|max:100',
            'email'    => 'required|email|unique:users,email',
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'rol_id'   => 'required|exists:roles,id',
            'foto'     => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $fotoPath = null;
        if ($request->hasFile('foto')) {
            $fotoPath = $request->file('foto')->store('fotos_perfil', 'privado');
        }

        User::create([
            'name'     => $request->name,
            'email'    => $request->email,
            'password' => Hash::make($request->password),
            'rol_id'   => $request->rol_id,
            'foto'     => $fotoPath,
            // Ruta exclusiva del Administrador (gestión interna de cuentas):
            // verificado desde que se crea, cualquiera sea el rol elegido.
            'email_verified_at' => now(),
        ]);

        return redirect()->route('users.index')->with('success', 'Usuario creado correctamente.');
    }


    // =========================
    // Mostrar formulario para editar
    // =========================
    public function edit($id)
    {
        $usuario = User::findOrFail($id);  // Esto lanza 404 si no existe
        $this->authorize('update', $usuario);
        $roles = Rol::all();

        return view('users.edit', compact('usuario', 'roles'));
    }



    // =========================
    // Actualizar usuario
    // =========================
    public function update(Request $request, $id)
    {
        $usuario = User::findOrFail($id);
        $this->authorize('update', $usuario);

        $request->validate([
            'name'   => 'required|string|max:100|unique:users,name,' . $usuario->id,
            'email'  => 'required|email|unique:users,email,' . $usuario->id,
            'foto'   => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $usuario->name    = $request->name;
        $usuario->email   = $request->email;
        // rol_id NO se toca — se asigna solo al crear

        if ($request->hasFile('foto')) {
            if ($usuario->foto) {
                Storage::disk('privado')->delete($usuario->foto);
            }
            $usuario->foto = $request->file('foto')->store('fotos_perfil', 'privado');
        }

        if ($request->filled('password')) {
            $request->validate(['password' => ['confirmed', Password::defaults()]]);
            $usuario->password = Hash::make($request->password);
        }

        $usuario->save();

        return redirect()->route('users.index')->with('success', 'Usuario actualizado correctamente.');
    }

    // =========================
    // Eliminación lógica del usuario
    // =========================
    public function destroy($id)
    {
        $usuario = User::findOrFail($id);
        $this->authorize('delete', $usuario);

        if ($usuario->id === auth()->id()) {
            return back()->with('error', 'No podés eliminar tu propia cuenta.');
        }

        $usuario->tokens()->delete();
        $usuario->delete();


        return redirect()->route('users.index')->with('success', 'Usuario eliminado lógicamente.');
    }

    /**
     * Sirve la foto de perfil del usuario desde el disco privado.
     * Cada uno ve la suya; el personal ve todas; las de entrenadores son
     * visibles para cualquiera (ya son públicas en la home).
     */
    public function foto(User $user)
    {
        $quien = auth()->user();

        abort_unless(
            $quien->id === $user->id
                || $quien->hasRole('Administrador')
                || $quien->hasRole('Recepcionista')
                || $quien->hasRole('Entrenador')
                || $user->hasRole('Entrenador'),
            403
        );

        $foto = $user->foto;

        abort_unless($foto && Storage::disk('privado')->exists($foto), 404);

        return Storage::disk('privado')->response($foto);
    }
}
