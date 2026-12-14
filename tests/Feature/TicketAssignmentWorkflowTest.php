<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Estado;
use App\Models\Prioridad;
use App\Models\Rol;
use App\Models\Ticket;
use App\Models\TipoSolicitud;
use App\Models\Unidad;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TicketAssignmentWorkflowTest extends TestCase
{
    private Unidad $unidad;
    private Categoria $categoria;
    private TipoSolicitud $tipoSolicitud;
    private Prioridad $prioridad;
    private User $solicitante;
    private array $staff = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->registerSqliteDateFunctions();
        $this->createTestSchema();
        $this->createTestData();

        Mail::fake();
    }

    public function test_assignment_tabs_and_my_assigned_hide_a_ticket_after_resolution(): void
    {
        foreach (['Admin', 'Gestor'] as $rol) {
            $staff = $this->staff[$rol];
            $ticket = $this->crearTicket();
            $this->actingAs($staff);

            $this->assertTicketEnListado($ticket, 'asignar', 'sin_asignar', true);
            $this->assertTicketEnListado($ticket, 'asignar', 'proceso', false);
            $this->assertTicketEnListado($ticket, 'mis_asignados', null, false);

            $this->patchJson(route(strtolower($rol) . '.actualizar-tecnico', $ticket), [
                'tecnico_id' => $staff->id,
            ])->assertOk()->assertJson(['success' => true]);

            $this->assertDatabaseHas('tickets', [
                'id' => $ticket->id,
                'tecnico_id' => $staff->id,
                'estado_id' => 2,
            ]);
            $this->assertTicketEnListado($ticket, 'asignar', 'sin_asignar', false);
            $this->assertTicketEnListado($ticket, 'asignar', 'proceso', true);
            $this->assertTicketEnListado($ticket, 'mis_asignados', null, true);

            $this->withHeader('X-Requested-With', 'XMLHttpRequest')
                ->patchJson(route(strtolower($rol) . '.tickets.resolver', ['id' => $ticket->id]))
                ->assertOk()
                ->assertJson(['success' => true]);

            $this->assertDatabaseHas('tickets', [
                'id' => $ticket->id,
                'estado_id' => 3,
            ]);
            $this->assertTicketEnListado($ticket, 'asignar', 'sin_asignar', false);
            $this->assertTicketEnListado($ticket, 'asignar', 'proceso', false);
            $this->assertTicketEnListado($ticket, 'mis_asignados', null, false);
        }
    }

    public function test_old_technician_cannot_close_a_ticket_after_reassignment_or_return_to_queue(): void
    {
        $admin = $this->staff['Admin'];
        $gestor = $this->staff['Gestor'];
        $cerrar = fn (User $quien, Ticket $t) => $this->actingAs($quien)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->patchJson(route(($quien->is($admin) ? 'admin' : 'gestor') . '.tickets.resolver', ['id' => $t->id]));
        $asignar = fn (Ticket $t, ?int $tecnicoId) => $this->actingAs($admin)
            ->patchJson(route('admin.actualizar-tecnico', $t), ['tecnico_id' => $tecnicoId]);

        //---1) reasignado: el gestor tenía el ticket, el admin se lo pasa a sí mismo
        $ticket = $this->crearTicket();
        $asignar($ticket, $gestor->id)->assertOk();
        $asignar($ticket, $admin->id)->assertOk();

        $cerrar($gestor, $ticket)->assertStatus(422)->assertJson(['success' => false]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'estado_id' => 2, 'tecnico_id' => $admin->id]);

        //---el técnico nuevo sí puede cerrarlo
        $cerrar($admin, $ticket)->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'estado_id' => 3]);

        //---2) devuelto a pendientes: nadie puede cerrarlo hasta que se vuelva a asignar
        $ticket2 = $this->crearTicket();
        $asignar($ticket2, $gestor->id)->assertOk();
        $asignar($ticket2, null)->assertOk();

        $cerrar($gestor, $ticket2)->assertStatus(422);
        $this->assertDatabaseHas('tickets', ['id' => $ticket2->id, 'estado_id' => 1, 'tecnico_id' => null]);

        //---3) orden inverso: ya cerrado, no se puede reasignar ni devolver a pendientes
        $ticket3 = $this->crearTicket();
        $asignar($ticket3, $gestor->id)->assertOk();
        $cerrar($gestor, $ticket3)->assertOk();
        $asignar($ticket3, $admin->id)->assertStatus(422);
        $asignar($ticket3, null)->assertStatus(422);
        $this->assertDatabaseHas('tickets', ['id' => $ticket3->id, 'estado_id' => 3, 'tecnico_id' => $gestor->id]);
    }

    public function test_comentario_de_cierre_tiene_limite_y_el_correo_respeta_saltos_de_linea(): void
    {
        $gestor = $this->staff['Gestor'];
        $ticket = $this->crearTicket();
        $this->actingAs($this->staff['Admin'])
            ->patchJson(route('admin.actualizar-tecnico', $ticket), ['tecnico_id' => $gestor->id])->assertOk();
        $cerrar = fn (string $texto) => $this->actingAs($gestor)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->patchJson(route('gestor.tickets.resolver', ['id' => $ticket->id]), ['comentario_cierre' => $texto]);

        //---más de 2000 caracteres: se rechaza con mensaje claro y el ticket NO se cierra
        $cerrar(str_repeat('a', 2001))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'El comentario no puede superar los 2000 caracteres.']);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'estado_id' => 2]);

        //---2000 exactos: se cierra normal
        $cerrar(str_repeat('b', 2000))->assertOk()->assertJson(['success' => true]);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'estado_id' => 3]);

        //---el correo: saltos de línea como <br> y el HTML escapado
        $html = (new \App\Mail\TicketResueltoMail($ticket->fresh(), "Linea uno\nLinea <b>dos</b>"))->render();
        $this->assertStringContainsString('Linea uno<br />', $html);
        $this->assertStringContainsString('&lt;b&gt;dos&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>dos</b>', $html);

        //---comentarios normales: mismo límite de 2000 caracteres
        $comentar = fn (string $texto) => $this->actingAs($gestor)
            ->postJson(route('comentarios.store', $ticket->id), ['contenido' => $texto]);
        $comentar(str_repeat('c', 2001))
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'El comentario no puede superar los 2000 caracteres.']);
        $this->assertDatabaseMissing('comentarios', ['contenido' => str_repeat('c', 2001)]);
    }

    public function test_history_export_accepts_multiple_status_filters_for_admin_and_gestor(): void
    {
        $abierto = $this->crearTicket();
        $procesando = $this->crearTicket();
        $resuelto = $this->crearTicket();

        $procesando->update(['estado_id' => 2]);
        $resuelto->update(['estado_id' => 3]);

        foreach (['Admin', 'Gestor'] as $rol) {
            $this->actingAs($this->staff[$rol]);
            $prefijo = strtolower($rol);
            $url = '/' . $prefijo . '/reportes/exportar?tipo=excel&estado%5B%5D=2&estado%5B%5D=3';

            $response = $this->get($url)->assertOk();
            $csv = $response->streamedContent();

            $this->assertStringContainsString('TK' . str_pad($procesando->id, 5, '0', STR_PAD_LEFT), $csv);
            $this->assertStringContainsString('TK' . str_pad($resuelto->id, 5, '0', STR_PAD_LEFT), $csv);
            $this->assertStringNotContainsString('TK' . str_pad($abierto->id, 5, '0', STR_PAD_LEFT), $csv);

            $singleStateCsv = $this->get(
                '/' . $prefijo . '/reportes/exportar?tipo=excel&estado=2'
            )->assertOk()->streamedContent();

            $this->assertStringContainsString('TK' . str_pad($procesando->id, 5, '0', STR_PAD_LEFT), $singleStateCsv);
            $this->assertStringNotContainsString('TK' . str_pad($resuelto->id, 5, '0', STR_PAD_LEFT), $singleStateCsv);
        }
    }

    public function test_admin_and_gestor_history_render_the_compact_status_dropdown(): void
    {
        foreach (['Admin', 'Gestor'] as $rol) {
            $prefijo = strtolower($rol);
            $response = $this->actingAs($this->staff[$rol])->get('/' . $prefijo . '/historial');

            $response->assertOk()
                ->assertSee('filtroEstadoButton')
                ->assertSee('filtroEstadoTodos')
                ->assertSee('filtroEstadoOpciones');
        }
    }

    private function assertTicketEnListado(Ticket $ticket, string $tipo, ?string $estado, bool $esperado): void
    {
        $query = http_build_query(array_filter([
            'tipo' => $tipo,
            'estado' => $estado,
        ], static fn ($value) => $value !== null));

        $response = $this->getJson('/api/refresh?' . $query)->assertOk();
        $html = $response->json('html');
        $selectorTicket = 'data-id="' . $ticket->id . '"';

        if ($esperado) {
            $this->assertStringContainsString($selectorTicket, $html);
            return;
        }

        $this->assertStringNotContainsString($selectorTicket, $html);
    }

    private function crearTicket(): Ticket
    {
        return Ticket::create([
            'user_id' => $this->solicitante->id,
            'tecnico_id' => null,
            'categoria_id' => $this->categoria->id,
            'prioridad_id' => $this->prioridad->id,
            'tipo_solicitud_id' => $this->tipoSolicitud->id,
            'estado_id' => 1,
            'asunto' => 'Prueba automatizada de asignación',
            'descripcion' => 'Ticket creado por TicketAssignmentWorkflowTest',
        ]);
    }

    private function createTestSchema(): void
    {
        // Keep this test isolated: a project migration uses MySQL-only ALTER TABLE syntax.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_rol');
            $table->timestamps();
        });

        Schema::create('unidades', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_unidad');
            $table->timestamps();
        });

        Schema::create('estados', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_estado');
            $table->timestamps();
        });

        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_categoria');
            $table->unsignedBigInteger('unidad_id');
            $table->timestamps();
        });

        Schema::create('prioridades', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_prioridad');
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('cargo')->nullable();
            $table->unsignedBigInteger('rol_id');
            $table->unsignedBigInteger('unidad_id')->nullable();
            $table->boolean('activo')->default(true);
            $table->string('telefono')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('tipo_solicitudes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre_tipo_solicitud');
            $table->text('descripcion_solicitud')->nullable();
            $table->unsignedBigInteger('categoria_id');
            $table->timestamps();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('tecnico_id')->nullable();
            $table->unsignedBigInteger('categoria_id');
            $table->unsignedBigInteger('prioridad_id');
            $table->unsignedBigInteger('tipo_solicitud_id');
            $table->unsignedBigInteger('estado_id');
            $table->string('asunto');
            $table->text('descripcion');
            $table->string('drive_link')->nullable();
            $table->dateTime('fecha_vencimiento_sla')->nullable();
            $table->string('estado_sla')->nullable();
            $table->dateTime('fecha_cierre')->nullable();
            $table->unsignedInteger('tiempo_respuesta')->nullable();
            $table->timestamps();
        });

        Schema::create('comentarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id');
            $table->foreignId('user_id');
            $table->text('contenido');
            $table->boolean('es_privado')->default(false);
            $table->timestamps();
        });
    }

    private function createTestData(): void
    {
        $rolAdmin = Rol::create(['nombre_rol' => 'Admin']);
        Rol::create(['nombre_rol' => 'Usuario']);
        $rolGestor = Rol::create(['nombre_rol' => 'Gestor']);

        $this->unidad = Unidad::create(['nombre_unidad' => 'Unidad de prueba']);
        $this->categoria = Categoria::create([
            'nombre_categoria' => 'Categoría de prueba',
            'unidad_id' => $this->unidad->id,
        ]);
        $this->tipoSolicitud = TipoSolicitud::create([
            'nombre_tipo_solicitud' => 'Soporte',
            'descripcion_solicitud' => 'Prueba automatizada',
            'categoria_id' => $this->categoria->id,
        ]);
        $this->prioridad = Prioridad::create(['nombre_prioridad' => 'Alta']);

        Estado::create(['id' => 1, 'nombre_estado' => 'abierto']);
        Estado::create(['id' => 2, 'nombre_estado' => 'procesando']);
        Estado::create(['id' => 3, 'nombre_estado' => 'resuelto']);
        Estado::create(['id' => 4, 'nombre_estado' => 'equivocado']);
        Estado::create(['id' => 5, 'nombre_estado' => 'no corresponde']);

        $this->staff['Admin'] = User::create([
            'name' => 'Admin de prueba',
            'email' => 'admin@example.test',
            'password' => 'secret',
            'rol_id' => $rolAdmin->id,
            'unidad_id' => $this->unidad->id,
            'activo' => true,
        ]);
        $this->staff['Gestor'] = User::create([
            'name' => 'Gestor de prueba',
            'email' => 'gestor@example.test',
            'password' => 'secret',
            'rol_id' => $rolGestor->id,
            'unidad_id' => $this->unidad->id,
            'activo' => true,
        ]);
        $this->solicitante = User::create([
            'name' => 'Solicitante de prueba',
            'email' => 'solicitante@example.test',
            'password' => 'secret',
            'rol_id' => 2,
            'unidad_id' => $this->unidad->id,
            'activo' => true,
        ]);
    }

    private function registerSqliteDateFunctions(): void
    {
        $pdo = DB::connection('sqlite')->getPdo();
        $pdo->sqliteCreateFunction('MONTH', static fn ($date) => $date ? (int) date('m', strtotime($date)) : null);
        $pdo->sqliteCreateFunction('YEAR', static fn ($date) => $date ? (int) date('Y', strtotime($date)) : null);
    }
}
