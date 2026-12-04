<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contadores_documentos', function (Blueprint $table): void {
            $table->index('document_type_id', 'contadores_documentos_tipo_documental_idx');
            $table->unique(['origin_unit_id', 'document_type_id', 'year'], 'series_correlativas_por_unidad');
        });

        // MySQL requiere conservar un índice alternativo para la llave foránea.
        Schema::table('contadores_documentos', function (Blueprint $table): void {
            $table->dropUnique('series_correlativas_institucionales');
        });

        Schema::table('documentos', function (Blueprint $table): void {
            $table->index('document_type_id', 'documentos_tipo_documental_correlativo_idx');
            $table->unique(['origin_unit_id', 'document_type_id', 'correlative_year', 'correlative_number'], 'documents_correlative_unit_series_unique');
        });

        Schema::table('documentos', function (Blueprint $table): void {
            $table->dropUnique('documents_correlative_series_unique');
        });

        $now = now();
        $series = DB::table('documentos')
            ->whereNotNull('origin_unit_id')
            ->whereNotNull('document_type_id')
            ->whereNotNull('correlative_year')
            ->whereNotNull('correlative_number')
            ->selectRaw('origin_unit_id, document_type_id, correlative_year as year, MAX(correlative_number) as last_number')
            ->groupBy('origin_unit_id', 'document_type_id', 'correlative_year')
            ->get();

        foreach ($series as $seriesItem) {
            DB::table('contadores_documentos')->insertOrIgnore([
                'origin_unit_id' => $seriesItem->origin_unit_id,
                'document_type_id' => $seriesItem->document_type_id,
                'year' => $seriesItem->year,
                'last_number' => $seriesItem->last_number,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('documentos', function (Blueprint $table): void {
            $table->dropUnique('documents_correlative_unit_series_unique');
            $table->unique(['document_type_id', 'correlative_year', 'correlative_number'], 'documents_correlative_series_unique');
            $table->dropIndex('documentos_tipo_documental_correlativo_idx');
        });

        Schema::table('contadores_documentos', function (Blueprint $table): void {
            $table->dropUnique('series_correlativas_por_unidad');
            $table->unique(['document_type_id', 'year'], 'series_correlativas_institucionales');
            $table->dropIndex('contadores_documentos_tipo_documental_idx');
        });
    }
};
