<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('configuraciones')) {
            Schema::create('configuraciones', function (Blueprint $table) {
                $table->string('clave', 60)->primary();
                $table->json('valor');
                $table->timestamps();
            });
        }

        // Índices compuestos para acelerar consultas con 3,000+ productos en Aiven/MySQL
        if (Schema::hasTable('productos')) {
            $indexes = collect(DB::select('SHOW INDEX FROM productos'))->pluck('Key_name')->unique()->all();

            Schema::table('productos', function (Blueprint $table) use ($indexes) {
                if (!in_array('idx_prod_web_cat', $indexes, true)) {
                    $table->index(['activo', 'visible_web', 'id_categoria'], 'idx_prod_web_cat');
                }
                if (!in_array('idx_prod_activo_nombre', $indexes, true)) {
                    $table->index(['activo', 'nombre'], 'idx_prod_activo_nombre');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('productos')) {
            Schema::table('productos', function (Blueprint $table) {
                $table->dropIndex('idx_prod_web_cat');
                $table->dropIndex('idx_prod_activo_nombre');
            });
        }
        Schema::dropIfExists('configuraciones');
    }
};
