<?php

namespace Tests\Feature\Security;

use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Fix 8: las pantallas de cuentas piden volver a escribir la contraseña. */
class ConfirmacionDeCuentasTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Sede::firstOrCreate(['nombre' => 'Sede Principal']);

        return User::factory()->create([
            'rol_id' => Rol::firstOrCreate(['nombre' => 'Administrador'])->id,
            'password' => Hash::make('Original123'),
        ]);
    }

    /** Sesión real (por el formulario de login): todavía sin confirmar. */
    private function entrar(User $u): void
    {
        $this->post('/login', ['email' => $u->email, 'password' => 'Original123']);
        $this->assertAuthenticatedAs($u);
    }

    public function test_todas_las_rutas_de_cuentas_exigen_confirmacion(): void
    {
        $revisadas = 0;

        foreach (Route::getRoutes() as $ruta) {
            // entrenadores.foto_publica queda fuera: es la foto de la home.
            if (! preg_match('/^(users|administradores|entrenadores|recepcionistas)\.(index|create|store|edit|update|destroy)$/', (string) $ruta->getName())) {
                continue;
            }
            $this->assertContains('password.confirm', $ruta->gatherMiddleware(), $ruta->getName());
            $revisadas++;
        }

        $this->assertSame(24, $revisadas);
    }

    public function test_sin_confirmar_no_se_cambia_el_correo_ni_la_clave_de_un_admin(): void
    {
        $u = $this->admin();
        $correo = $u->email;
        $this->entrar($u);

        $this->put("/users/{$u->id}", [
            'name' => $u->name, 'email' => 'robado@test.invalid',
            'password' => 'Robada-clave-1', 'password_confirmation' => 'Robada-clave-1',
        ])->assertRedirect(route('password.confirm'));

        $this->assertSame($correo, $u->fresh()->email);
        $this->assertTrue(Hash::check('Original123', $u->fresh()->password));
        $this->get('/administradores')->assertRedirect(route('password.confirm'));
        $this->delete("/users/{$u->id}")->assertRedirect(route('password.confirm'));
    }

    public function test_flujo_completo_mi_perfil_confirmar_y_volver(): void
    {
        $u = $this->admin();
        $this->entrar($u);

        $this->get("/users/{$u->id}/edit")->assertRedirect(route('password.confirm'));
        $this->get('/confirm-password')->assertOk()
            ->assertSee('Confirmar contraseña')
            ->assertSee('Volver al panel sin confirmar');

        $this->post('/confirm-password', ['password' => 'incorrecta'])->assertSessionHasErrors('password');
        $this->assertSame('La contraseña proporcionada es incorrecta.', session('errors')->first('password'));

        // Tras equivocarse puede reintentar y vuelve a donde quería ir.
        $this->post('/confirm-password', ['password' => 'Original123'])
            ->assertRedirect(url("/users/{$u->id}/edit"));
        $this->get("/users/{$u->id}/edit")->assertOk();
        $this->put("/users/{$u->id}", ['name' => $u->name, 'email' => 'nuevo@test.invalid'])->assertSessionHasNoErrors();
        $this->assertSame('nuevo@test.invalid', $u->fresh()->email);
    }

    public function test_sin_confirmar_el_resto_del_panel_sigue_accesible(): void
    {
        $this->entrar($this->admin());

        $this->get('/dashboard/index')->assertOk();
        $this->get('/clientes')->assertOk();
        $this->get('/profile')->assertOk();
        $this->post('/logout')->assertRedirect('/');
    }

    public function test_la_confirmacion_vence_a_los_30_minutos(): void
    {
        $this->assertSame(1800, config('auth.password_timeout'));
        $this->freezeTime();
        $this->entrar($this->admin());
        $this->post('/confirm-password', ['password' => 'Original123']);

        $this->travel(29)->minutes();
        $this->get('/users')->assertOk();

        $this->travel(2)->minutes(); // 31 desde la confirmación, aunque hubo actividad
        $this->get('/users')->assertRedirect(route('password.confirm'));
    }

    public function test_agotar_los_intentos_de_confirmacion_bloquea_solo_por_un_rato(): void
    {
        $this->entrar($this->admin());
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/confirm-password', ['password' => 'mala']);
        }
        $this->post('/confirm-password', ['password' => 'Original123'])->assertSessionHasErrors('password');

        $this->travel(181)->seconds(); // primer bloqueo: 3 minutos

        $this->post('/confirm-password', ['password' => 'Original123'])->assertRedirect();
        $this->get('/users')->assertOk();
    }

    public function test_confirmar_no_abre_las_pantallas_a_otros_roles(): void
    {
        Sede::firstOrCreate(['nombre' => 'Sede Principal']);
        $recep = User::factory()->create(['rol_id' => Rol::firstOrCreate(['nombre' => 'Recepcionista'])->id]);

        $this->actingAs($recep)->get('/users')->assertForbidden();
    }
}
