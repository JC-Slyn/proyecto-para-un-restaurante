<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class IconPresentationTest extends TestCase
{
    public function test_contextual_parts_exist_without_changing_icon_names_or_accessibility(): void
    {
        $parts = [
            'panel' => ['tile', 4],
            'pedidos' => ['order-lines', 2],
            'mas' => ['plus-stem', 1],
            'descargar' => ['download-arrow', 1],
            'cocina' => ['chef-top', 1],
            'mesas' => ['chair', 2],
            'menu' => ['menu-cover', 1],
            'plato' => ['cutlery', 1],
            'verificar' => ['check', 1],
            'editar' => ['pencil', 1],
            'eliminar' => ['bin-lid', 1],
            'clientes' => ['companion', 1],
            'usuarios' => ['user-head', 1],
            'reportes' => ['chart-line', 1],
            'alerta' => ['exclamation', 1],
            'salir' => ['exit-arrow', 1],
            'imprimir' => ['paper', 1],
            'calendario' => ['calendar-page', 1],
            'candado' => ['shackle', 1],
            'sol' => ['sun-rays', 1],
        ];
        foreach ($parts as $name => [$part, $count]) {
            $html = Blade::render('<x-icon :name="$name" :size="20" />', ['name' => $name]);
            $this->assertStringContainsString('data-icon="' . $name . '"', $html);
            $this->assertStringContainsString('aria-hidden="true"', $html);
            $this->assertSame($count, substr_count($html, 'data-motion-part="' . $part . '"'), $name);
        }
        foreach (['verificar', 'reportes'] as $name) {
            $this->assertStringContainsString(
                'pathLength="1"',
                Blade::render('<x-icon :name="$name" />', ['name' => $name]),
            );
        }
    }

    public function test_clock_category_blocks_and_download_keep_their_approved_shapes(): void
    {
        $clock = Blade::render('<x-icon name="reloj" />');
        $this->assertStringContainsString(
            '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            self::normalizeMarkup($clock),
        );
        $this->assertStringNotContainsString('data-motion-part', $clock);
        $categories = Blade::render('<x-icon name="categorias" />');
        $this->assertSame(3, substr_count($categories, 'data-category-block='));
        foreach (['top', 'middle', 'bottom'] as $position) {
            $this->assertStringContainsString('data-category-block="' . $position . '"', $categories);
        }
        $this->assertStringNotContainsString('data-motion-part', $categories);
        $download = Blade::render('<x-icon name="descargar" />');
        $this->assertStringContainsString('d="M12 3v12M7 10l5 5 5-5"', $download);
        $this->assertStringContainsString('d="M4 21h16"', $download);
    }
}
