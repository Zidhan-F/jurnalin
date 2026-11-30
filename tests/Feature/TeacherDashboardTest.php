<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_is_a_simple_task_list(): void
    {
        $this->seed();
        $this->actingAs($this->userByEmail('guru.perhotelan@smkn1par-bdg.sch.id'))->get('/teacher')->assertOk()
            ->assertSee('Yang perlu dikerjakan')->assertSee('Jurnal perlu diperiksa')->assertSee('Setup Meja Prasmanan')
            ->assertDontSee('kpi-card', false)->assertDontSee('class="donut"', false);
    }
}
