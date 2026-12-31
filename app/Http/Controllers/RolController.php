<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Rol;

class RolController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $roles = Rol::all(); // o algún filtro si tienes roles eliminados
        return view('roles.index', compact('roles'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view(view: 'roles.create');

    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:100|unique:roles,nombre',
        ]);

        Rol::create($request->only('nombre'));

        return redirect()->route('roles.index')->with('success', 'Rol creado exitosamente');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $rol = Rol::findOrFail($id);

        return view('roles.edit', compact('rol'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $rol = Rol::findOrFail($id);

        if ($this->esRolDelSistema($rol)) {
            return back()->with('error', 'Los roles del sistema no se pueden renombrar.');
        }

        $request->validate([
            'nombre' => 'required|string|max:100|unique:roles,nombre,'.$rol->id,
        ]);

        $rol->update($request->only('nombre'));

        return redirect()->route('roles.index')->with('success', 'Rol actualizado exitosamente');
    }

    /**
     * Remove the specified resource from storage.
     */
public function destroy(string $id)
{
    $rol = Rol::findOrFail($id);

    if ($this->esRolDelSistema($rol)) {
        return back()->with('error', 'Los roles del sistema no se pueden eliminar.');
    }

    $rol->delete(); // Soft delete (marca fecha en deleted_at)

    return redirect()->route('roles.index')->with('success', 'Rol eliminado exitosamente.');
}

    private function esRolDelSistema(Rol $rol): bool
    {
        return in_array($rol->nombre, ['Administrador', 'Recepcionista', 'Entrenador', 'Cliente'], true);
    }

}
