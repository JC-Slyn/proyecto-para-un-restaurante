<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_has_visible_labels_and_preserves_password_visibility_control(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<label for="correo">Correo electrónico</label>', false)
            ->assertSee('<label for="password">Contraseña</label>', false)
            ->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('aria-controls="password"', false)
            ->assertSee('data-target="password"', false)
            ->assertSee('onclick="togglePasswordVisibility(this)"', false)
            ->assertSee('name="_token"', false)
            ->assertSee('logo-pollo-soffy.png', false)
            ->assertSee('letras-pollos-soffy-final.png', false)
            ->assertSee('decoracion-cocina-login.png', false)
            ->assertDontSee('Mantener sesión iniciada')
            ->assertDontSee('Recuperar contraseña')
            ->assertDontSee('Registrarse');
    }

    public function test_login_errors_are_associated_with_invalid_inputs_and_never_refill_password(): void
    {
        $this->from(route('login'))
            ->post(route('login.store'), [
                'correo' => 'correo-invalido',
                'password' => '',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['correo', 'password']);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('id="login-error"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('aria-invalid="true" aria-describedby="login-error"', false)
            ->assertSee('value="correo-invalido"', false)
            ->assertDontSee('name="password" value=', false);
    }
}
