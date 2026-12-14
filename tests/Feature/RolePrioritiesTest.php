<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePrioritiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_gets_relevant_work_actions_with_permitted_destinations(): void
    {
        $labels = [
            'Administrador' => [
                'Tu centro de gestión',
                'Supervisar entregas',
                'Gestionar el menú',
                'Revisar resultados',
            ],
            'Mesero' => ['Primero, la atención', 'Entregar pedidos', 'Buscar una mesa', 'Gestionar pedidos'],
            'Cocina' => [
                'Organiza tu cocina',
                'Revisar comandas nuevas',
                'Continuar preparación',
                'Consultar pedidos listos',
            ],
        ];
        foreach ($labels as $role => $texts) {
            $user = User::factory()->create(['id_rol' => Role::where('nombre', $role)->value('id')]);
            $response = $this->actingAs($user)
                ->get('/dashboard')
                ->assertOk()
                ->assertSeeFormatted('data-service-alerts', false);
            foreach ($texts as $text) {
                $response->assertSeeFormatted($text);
            }
            if ($role !== 'Administrador') {
                $response
                    ->assertDontSeeFormatted('Revisar resultados')
                    ->assertDontSeeFormatted('Gestionar el menú');
            }
            if ($role === 'Cocina') {
                $response->assertDontSeeFormatted('Nuevo pedido')->assertDontSeeFormatted('Entregar pedidos');
            }
            $dom = new \DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $dom->loadHTML($response->getContent());
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $nodes = (new \DOMXPath($dom))->query('//nav[contains(@class,"role-actions")]/a');
            $this->assertSame(3, $nodes->length);
            $defaultAction = match ($role) {
                'Administrador' => 'Revisar resultados',
                'Mesero' => 'Buscar una mesa',
                'Cocina' => 'Revisar comandas nuevas',
            };
            $this->assertStringContainsString('is-featured', $nodes[0]->getAttribute('class'));
            $this->assertStringContainsString($defaultAction, $nodes[0]->textContent);
            foreach ($nodes as $node) {
                $this->get($node->getAttribute('href'))->assertOk();
            }
        }
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/login')->assertDontSeeFormatted('data-service-alerts', false);
    }
}
