<?php

namespace Tests\Feature;

use App\Models\Career;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_visit_the_generator(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/generator')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Generator')
                ->has('modules', 0)
                ->where('isAdmin', false));
    }

    public function test_coordinator_can_toggle_a_module_from_an_assigned_career(): void
    {
        $career = Career::query()->create(['name' => 'CARRERA UNO', 'sort_order' => 1]);
        $other = Career::query()->create(['name' => 'CARRERA DOS', 'sort_order' => 2]);

        $user = User::factory()->create(['role' => 'coordinador']);
        $user->careers()->attach($career);

        $module = $this->moduleFor($career, true);
        $otherModule = $this->moduleFor($other, true);

        $this->actingAs($user)
            ->patch("/generator/modules/{$module->id}/toggle")
            ->assertRedirect();

        $this->assertFalse($module->refresh()->habilitado);

        $this->actingAs($user)
            ->patch("/generator/modules/{$otherModule->id}/toggle")
            ->assertForbidden();
    }

    public function test_only_admins_can_manage_users(): void
    {
        $coordinator = User::factory()->create(['role' => 'coordinador']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($coordinator)->get('/admin/users')->assertForbidden();
        $this->actingAs($admin)->get('/admin/users')->assertOk();

        $this->actingAs($admin)->post('/admin/users', [
            'name' => 'Nuevo Coordinador',
            'email' => 'nuevo@itsjapon.edu.ec',
            'role' => 'coordinador',
            'active' => true,
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'careers' => [],
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'nuevo@itsjapon.edu.ec']);
    }

    private function moduleFor(Career $career, bool $enabled): Module
    {
        return Module::query()->create([
            'career_id' => $career->id,
            'mes' => 'DICIEMBRE',
            'nivel' => 'PRIMER NIVEL',
            'modulo' => '1',
            'asignatura' => 'ASIGNATURA DE PRUEBA',
            'docente' => 'DOCENTE DE PRUEBA',
            'inicio_lunes_iso' => '2026-12-07',
            'fin_iso' => null,
            'fin_texto' => 'Consultar Aula Virtual',
            'clases' => ['2026-12-08'],
            'cronograma_eventos' => [],
            'horario' => '20:00 a 22:00 horas',
            'habilitado' => $enabled,
            'sort_order' => 0,
        ]);
    }
}
