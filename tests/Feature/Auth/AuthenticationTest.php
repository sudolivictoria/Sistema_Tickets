<?php

namespace Tests\Feature\Auth;

use App\Models\Rol;
use App\Models\Unidad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pruebas del login propio del sistema (LoginController + CheckRole + EnsureUserIsActive).
 * Reemplaza el test de plantilla de Breeze, que probaba pantallas que este sistema no usa.
 */
class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private Unidad $unidad;

    protected function setUp(): void
    {
        parent::setUp();

        //---mismo orden de ids que CheckRole: Admin=1, Usuario=2, Gestor=3
        Rol::create(['nombre_rol' => 'Admin']);
        Rol::create(['nombre_rol' => 'Usuario']);
        Rol::create(['nombre_rol' => 'Gestor']);
        $this->unidad = Unidad::create(['nombre_unidad' => 'USTS']);
    }

    private function crearUsuario(string $rol, array $extra = []): User
    {
        return User::create(array_merge([
            'name' => "{$rol} de prueba",
            'email' => strtolower($rol) . '@test.com',
            'password' => Hash::make('secreto123'),
            'rol_id' => Rol::where('nombre_rol', $rol)->value('id'),
            'unidad_id' => $this->unidad->id,
            'cargo' => 'Pruebas',
            'activo' => true,
        ], $extra));
    }

    public function test_la_pantalla_de_login_se_muestra(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_cada_rol_entra_a_su_dashboard(): void
    {
        foreach (['Admin' => '/admin/dashboard', 'Usuario' => '/usuario/dashboard', 'Gestor' => '/gestor/dashboard'] as $rol => $destino) {
            $usuario = $this->crearUsuario($rol);

            $this->post('/login', ['email' => $usuario->email, 'password' => 'secreto123'])
                ->assertRedirect($destino);
            $this->assertAuthenticatedAs($usuario);

            $this->post('/logout');
        }
    }

    public function test_contrasena_incorrecta_no_entra(): void
    {
        $usuario = $this->crearUsuario('Usuario');

        $this->post('/login', ['email' => $usuario->email, 'password' => 'incorrecta'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cuenta_desactivada_no_entra(): void
    {
        $usuario = $this->crearUsuario('Usuario', ['activo' => false]);

        $this->post('/login', ['email' => $usuario->email, 'password' => 'secreto123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_se_bloquea_despues_de_5_intentos_fallidos(): void
    {
        $usuario = $this->crearUsuario('Usuario');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $usuario->email, 'password' => 'incorrecta']);
        }

        //---el 6.º intento, aunque sea con la contraseña correcta, queda bloqueado
        $this->post('/login', ['email' => $usuario->email, 'password' => 'secreto123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_cerrar_sesion(): void
    {
        $usuario = $this->crearUsuario('Usuario');

        $this->actingAs($usuario)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_un_usuario_no_entra_a_pantallas_de_admin_ni_gestor(): void
    {
        $usuario = $this->crearUsuario('Usuario');

        $this->actingAs($usuario)->get('/admin/dashboard')->assertRedirect('/login');
        $this->assertGuest(); //---CheckRole cierra la sesión ante un acceso no autorizado

        $this->actingAs($usuario)->get('/gestor/asignar-tickets')->assertRedirect('/login');
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->get('/usuario/mis-tickets')->assertRedirect('/login');
    }
}
