<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sapaan dashboard memakai foto profil sendiri bila ada, selain itu karakter peran. */
class DashboardPhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_greeting_uses_own_photo_when_uploaded(): void
    {
        $this->seed();
        $admin = $this->userByEmail('admin@smkn1par-bdg.sch.id');
        $nadia = $this->userByEmail('siswa.nadia@smkn1par-bdg.sch.id');

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('/images/characters/admin.webp', false);
        $this->actingAs($nadia)->get('/student')->assertOk()->assertSee('/images/characters/student-hero-female.webp', false);

        foreach ([$admin, $nadia] as $user) {
            TenantContext::runForUser($user, fn () => $user->forceFill(['avatar_path' => "schools/{$user->school_id}/avatars/foto-uji.webp"])->save());
        }

        $this->actingAs($this->userByEmail('admin@smkn1par-bdg.sch.id'))->get('/admin')->assertOk()
            ->assertSee('/media/schools/'.$admin->school_id.'/avatars/foto-uji.webp', false)->assertDontSee('/images/characters/admin.webp', false);
        $this->actingAs($this->userByEmail('siswa.nadia@smkn1par-bdg.sch.id'))->get('/student')->assertOk()
            ->assertSee('/media/schools/'.$nadia->school_id.'/avatars/foto-uji.webp', false)->assertDontSee('student-hero-female.webp', false);
    }
}
