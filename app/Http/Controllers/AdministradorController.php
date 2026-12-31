<?php

namespace App\Http\Controllers;

use App\Models\Administrador;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AdministradorController extends Controller
{
public function index(Request $request)
{
    $buscar = $request->input('buscar');

    $administradores = Administrador::with(['persona', 'user'])
        ->when($buscar, function($query, $buscar) {
            $query->whereHas('persona', function($q) use ($buscar) {
                $q->whereRaw("CONCAT(nombre_completo, ' ', apellido_paterno, ' ', apellido_materno) LIKE ?", ["%{$buscar}%"])
                  ->orWhere('ci', 'LIKE', "%{$buscar}%");
            })
            ->orWhereHas('user', function($q) use ($buscar) {
                $q->where('email', 'LIKE', "%{$buscar}%");
            });
        })
        ->orderByDesc('id_administrador')
        ->paginate(20)
        ->withQueryString();

    return view('administradores.index', compact('administradores'));
}


    public function create()
    {
        return view('administradores.create');
    }

    public function store(Request $request)
    {
        $request->validate([
            // Validación persona
            'nombre_completo'  => 'required|string|max:255',
            'apellido_paterno' => 'required|string|max:255',
            'apellido_materno' => 'required|string|max:255',
            'ci'               => 'required|string|max:20|unique:personas,ci',
            'telefono'         => 'nullable|regex:/^\+\d{7,15}$/|unique:personas,telefono',
            'genero'           => 'required|in:masculino,femenino,otro',
            'fecha_nacimiento' => 'required|date',

            // Validación usuario
            'name'     => 'required|string|max:255|unique:users,name',
            'email'    => 'required|email|unique:users,email',
            'password' => ['required', 'confirmed', Password::defaults()],

            // Validación administrador
            'nivel_acceso'    => 'required|in:superadmin,gestion,finanzas',
            'area_responsable' => 'required|string|max:255',
            'estado'          => 'required|in:activo,inactivo',
        ]);

        DB::transaction(function () use ($request) {
            $persona = Persona::create($request->only([
                'nombre_completo', 'apellido_paterno', 'apellido_materno',
                'ci', 'telefono', 'genero', 'fecha_nacimiento'
            ]));

            $rolAdmin = Rol::where('nombre', 'Administrador')->first();

            $usuario = User::create([
                'name'     => $request->name,
                'email'    => $request->email,
                'password' => Hash::make($request->password),
                'rol_id'   => $rolAdmin->id,
                // Personal: verificado desde que se crea, no requiere confirmar correo.
                'email_verified_at' => now(),
            ]);

            Administrador::create([
                'id_persona' => $persona->id_persona,
                'id_usuario' => $usuario->id,
                'nivel_acceso' => $request->nivel_acceso,
                'area_responsable' => $request->area_responsable,
                'estado' => $request->estado,
            ]);
        });

        return redirect()->route('administradores.index')->with('success', 'Administrador creado correctamente.');
    }

    public function edit($id)
    {
        $administrador = Administrador::with(['persona', 'user'])->findOrFail($id);
        return view('administradores.edit', compact('administrador'));
    }

    public function update(Request $request, $id)
    {
        $administrador = Administrador::with(['persona', 'user'])->findOrFail($id);

        $request->validate([
            'nombre_completo'  => 'required|string|max:255',
            'apellido_paterno' => 'required|string|max:255',
            'apellido_materno' => 'required|string|max:255',
            'ci'               => 'required|string|max:20|unique:personas,ci,' . $administrador->persona->id_persona . ',id_persona',
            'telefono'         => 'nullable|regex:/^\+\d{7,15}$/|unique:personas,telefono,' . $administrador->persona->id_persona . ',id_persona',
            'genero'           => 'required|in:masculino,femenino,otro',
            'fecha_nacimiento' => 'required|date',

            'name'  => 'required|string|max:255|unique:users,name,' . $administrador->user->id,
            'email' => 'required|email|unique:users,email,' . $administrador->user->id,

            'nivel_acceso'    => 'required|in:superadmin,gestion,finanzas',
            'area_responsable' => 'required|string|max:255',
            'estado'          => ['required', 'in:activo,inactivo', function ($attr, $valor, $fail) use ($administrador) {
                if ($valor === 'inactivo' && $administrador->id_usuario === auth()->id()) {
                    $fail('No podés desactivar tu propia cuenta.');
                }
            }],

            // Opcional: cambiar la contraseña desde la edición. Sin
            // 'confirmed': este formulario tiene un solo input de
            // contraseña (ver administradores/edit.blade.php).
            'password'        => ['nullable', 'string', Password::defaults()],
        ]);

        DB::transaction(function () use ($request, $administrador) {
            $administrador->persona->update($request->only([
                'nombre_completo', 'apellido_paterno', 'apellido_materno',
                'ci', 'telefono', 'genero', 'fecha_nacimiento'
            ]));

            $usuarioData = [
                'name' => $request->name,
                'email' => $request->email,
            ];

            if ($request->filled('password')) {
                $usuarioData['password'] = Hash::make($request->password);
            }

            $administrador->user->update($usuarioData);

            $administrador->update([
                'nivel_acceso'    => $request->nivel_acceso,
                'area_responsable' => $request->area_responsable,
                'estado'          => $request->estado,
            ]);
        });

        return redirect()->route('administradores.index')->with('success', 'Administrador actualizado correctamente.');
    }

    public function destroy($id, \App\Services\BajaPersonalService $baja)
    {
        $administrador = Administrador::findOrFail($id);

        if ($administrador->id_usuario === auth()->id()) {
            return back()->with('error', 'No podés eliminar tu propia cuenta.');
        }

        // Eliminación lógica de la ficha y de su cuenta de acceso.
        $baja->darDeBaja($administrador);

        return redirect()->route('administradores.index')->with('success', 'Administrador eliminado correctamente.');
    }

}
