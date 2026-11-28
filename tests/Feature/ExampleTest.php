<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_returns_a_successful_response(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
    }

    public function test_home_page_is_in_spanish_and_only_offers_log_in(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="es"', false)
            ->assertSee('Gestión de venta de lotes')
            ->assertSee('Iniciar sesión')
            ->assertSee('href="'.route('login').'"', false)
            ->assertDontSee('/register')
            ->assertDontSee('Laravel has an incredibly rich ecosystem');
    }
}
