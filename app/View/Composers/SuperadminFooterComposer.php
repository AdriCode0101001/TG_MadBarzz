<?php

namespace App\View\Composers;

use App\Models\Administrador;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class SuperadminFooterComposer
{
    public const CACHE_KEY = 'footer.superadmin';

    public function compose(View $view): void
    {
        $datos = Cache::remember(self::CACHE_KEY, now()->addMinutes(10), function () {
            $admin = Administrador::with(['persona', 'user'])
                ->where('nivel_acceso', 'superadmin')
                ->first();

            return [
                'telefono' => $admin?->persona?->telefono,
                'email'    => $admin?->user?->email,
            ];
        });

        $view->with('superadmin', (object) [
            'persona' => (object) ['telefono' => $datos['telefono'] ?? null],
            'user'    => (object) ['email' => $datos['email'] ?? null],
        ]);
    }
}
