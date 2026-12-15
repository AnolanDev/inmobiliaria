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

    public function test_home_page_is_the_public_site_in_spanish_without_registration(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="es"', false)
            ->assertSee('Encuentre su')
            ->assertSee('<span class="text-dream">lote ideal</span>', false)
            ->assertSee('Comprar su lote en tres pasos')
            ->assertSee('Imágenes de referencia, sujetas a cambios.')
            ->assertDontSee('/register')
            ->assertDontSee('Laravel has an incredibly rich ecosystem');
    }
}
