<?php

namespace App\Console\Commands;

use App\Services\PanelDemoData;
use Illuminate\Console\Command;

class LoadPanelDemoData extends Command
{
    protected $signature = 'soffy:demo-panel {--apply : Crear los cinco pedidos demo y sus catálogos; sin esta opción solo consultar}';

    protected $description = 'Carga aditiva de demostración: cinco registros por catálogo y cinco pedidos, sin modificar usuarios.';

    /**
     * Comando: valida la solicitud explícita antes de cargar datos de demostración.
     */
    public function handle(PanelDemoData $demo): int
    {
        try {
            $result = $this->option('apply') ? $demo->create() : $demo->inspect();
            $this->line(
                json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            );
            if (!$this->option('apply')) {
                $this->comment(
                    'Solo lectura. Plan: +5 categorías, +5 productos, +5 clientes, +5 mesas, +5 pedidos (3 activos y 2 cerrados). Usuarios intactos.',
                );
            }

            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
