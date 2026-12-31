<?php

namespace App\Http\Controllers;

use App\Models\Membresia;
use Illuminate\Http\Request;

class MembresiaController extends Controller
{
    public function index()
    {
        $this->authorize('viewAny', Membresia::class);

        $membresias = Membresia::whereNull('deleted_at')->get();
        return view('membresias.index', compact('membresias'));
    }

    public function create()
    {
        $this->authorize('create', Membresia::class);

        return view('membresias.create');
    }

    public function store(Request $request)
    {
        $this->authorize('create', Membresia::class);

        $request->validate([
            'tipo_membresia' => 'required|string|max:50',
            'precio' => 'required|numeric|gt:0',
        ]);

        Membresia::create($request->only(['tipo_membresia', 'precio']));

        return redirect()->route('membresias.index')->with('success', 'Membresía creada correctamente.');
    }

    public function edit($id)
    {
        $membresia = Membresia::findOrFail($id);
        $this->authorize('update', $membresia);

        return view('membresias.edit', compact('membresia'));
    }

    public function update(Request $request, $id)
    {
        $membresia = Membresia::findOrFail($id);
        $this->authorize('update', $membresia);

        $request->validate([
            'tipo_membresia' => 'required|string|max:50',
            'precio' => 'required|numeric|gt:0',
        ]);

        $membresia->update($request->only(['tipo_membresia', 'precio']));

        return redirect()->route('membresias.index')->with('success', 'Membresía actualizada correctamente.');
    }

    public function destroy($id)
    {
        $membresia = Membresia::findOrFail($id);
        $this->authorize('delete', $membresia);
        $membresia->delete();

        return redirect()->route('membresias.index')->with('success', 'Membresía eliminada correctamente.');
    }
}
