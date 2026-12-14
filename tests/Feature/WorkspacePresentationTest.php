<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Role;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspacePresentationTest extends TestCase
{
    use RefreshDatabase;

    private function dom(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    public function test_register_forms_are_collapsed_and_lists_remain_outside_them(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['/menu', '/menu/categorias', '/mesas', '/clientes', '/usuarios', '/pedidos'] as $url) {
            $response = $this->get($url)->assertOk()->assertSeeFormatted('Abrir formulario');
            $dom = $this->dom($response->getContent());
            $this->assertSame(1, $dom->query('//details[@id="registro" and not(@open)]')->length, $url);
            $this->assertSame(
                0,
                $dom->query('//details//section[contains(@class,"category-list-card")]')->length,
                $url,
            );
            $this->assertSame(
                1,
                $dom->query('//section[contains(@class,"category-list-card")]')->length,
                $url,
            );
            $this->assertSame(0, $dom->query('//form//form')->length, $url);
        }
    }

    public function test_explicit_new_link_editing_and_validation_errors_open_the_form(): void
    {
        $this->actingAs(User::factory()->create());
        $category = Categoria::create(['nombre' => 'Bebidas', 'activo' => true, 'orden_visual' => 1]);
        foreach (['/pedidos?nuevo=1', '/menu/categorias?editar=' . $category->id] as $url) {
            $dom = $this->dom($this->get($url)->assertOk()->getContent());
            $this->assertSame(1, $dom->query('//details[@id="registro" and @open]')->length);
        }

        $this->from('/clientes')
            ->post('/clientes', ['nombre' => ''])
            ->assertSessionHasErrors('nombre');
        $response = $this->get('/clientes')->assertOk()->assertSeeFormatted('No se pudo guardar');
        $this->assertSame(1, $this->dom($response->getContent())->query('//details[@open]')->length);
    }

    public function test_kitchen_and_cook_dashboard_share_colors_without_workspace_layout_changes(): void
    {
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        foreach (['/cocina', '/dashboard'] as $url) {
            $response = $this->actingAs($cook)
                ->get($url)
                ->assertOk()
                ->assertDontSeeFormatted('Abrir formulario');
            $dom = $this->dom($response->getContent());
            $this->assertSame(
                1,
                $dom->query('//body[contains(concat(" ",normalize-space(@class)," ")," app-appearance ")]')
                    ->length,
            );
            $this->assertSame(
                0,
                $dom->query('//body[contains(concat(" ",normalize-space(@class)," ")," workspace-refined ")]')
                    ->length,
            );
        }
        $this->get('/menu')->assertOk()->assertDontSeeFormatted('Abrir formulario');
    }

    public function test_reports_offer_valid_shortcuts_without_changing_date_logic(): void
    {
        $this->actingAs(User::factory()->create());
        $response = $this->get('/reportes')->assertOk()->assertSeeFormatted('Últimos 7 días');
        $dom = $this->dom($response->getContent());
        $links = $dom->query('//nav[@aria-label="Períodos de consulta"]/a');
        $this->assertSame(3, $links->length);
        foreach ($links as $link) {
            $this->get($link->getAttribute('href'))->assertOk();
        }
    }
}
