<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_application_returns_a_successful_response(): void
    {
        $this->get('/')->assertStatus(200);
        $this->get('/reglamento-cuarenta')->assertStatus(200);
        $this->get('/privacidad')->assertStatus(200);
        $this->get('/terminos')->assertStatus(200);
        $this->get('/unirse')->assertStatus(200);
        $this->get('/manifest.webmanifest')->assertStatus(200);
    }
}
