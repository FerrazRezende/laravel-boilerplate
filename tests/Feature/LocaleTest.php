<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Identity\Models\User;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_can_pick_a_language(): void
    {
        $this->patchJson('/locale', ['locale' => 'es'])
            ->assertOk()
            ->assertJson(['locale' => 'es']);

        $this->assertSame('es', session('locale'));
    }

    public function test_the_session_choice_survives_signing_in(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->withSession(['locale' => 'pt'])
            ->get('/profile')
            ->assertInertia(fn ($page) => $page->where('locale', 'pt'));
    }

    public function test_framework_validation_messages_exist_in_portuguese_and_spanish(): void
    {
        $this->app->setLocale('pt');
        $this->assertSame('O campo nome é obrigatório.', __('validation.required', ['attribute' => 'nome']));

        $this->app->setLocale('es');
        $this->assertSame('El campo nombre es obligatorio.', __('validation.required', ['attribute' => 'nombre']));
    }
}
