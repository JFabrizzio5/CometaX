<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reporte de soluciones al cliente: qué se resolvió y qué se entregó en un
 * periodo, sin horas. Necesita saber qué se hizo en cada incidencia y cuándo
 * se terminó cada hito.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            // Qué se hizo para resolverla, en palabras del cliente. Sale en el reporte.
            $table->text('resolution')->nullable()->after('description');
        });

        Schema::table('milestones', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('status');
        });
        // Los hitos ya terminados toman su última modificación como fecha de entrega.
        DB::table('milestones')->where('status', 'done')->whereNull('completed_at')->update(['completed_at' => DB::raw('updated_at')]);

        Schema::create('solution_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->json('sections');
            $table->json('summary');
            $table->text('message')->nullable();
            $table->string('pdf_path');
            $table->char('sha256', 64);
            $table->json('recipients');
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('consultants')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solution_reports');
        Schema::table('milestones', fn (Blueprint $t) => $t->dropColumn('completed_at'));
        Schema::table('incidents', fn (Blueprint $t) => $t->dropColumn('resolution'));
    }
};
