<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contratación en línea: plantillas de contrato, documentos firmables
 * (contrato, ficha de proyecto, orden de servicio) y su bitácora encadenada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('version');
            // Mapa de posiciones de campos (resources/plantillas/{layout}.php). Sin mapa,
            // los datos del cliente van en una hoja anexa en lugar de sobre los campos.
            $table->string('layout')->nullable();
            $table->string('file_path');
            $table->char('sha256', 64);
            $table->unsignedSmallInteger('pages');
            $table->boolean('active')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('consultants')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('terms_versions', function (Blueprint $table) {
            $table->id();
            $table->string('version')->unique();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->string('file_path');
            $table->char('sha256', 64);
            $table->date('effective_at');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('consultants')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('project_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind'); // proyecto|modulo|servicio_extra|cambio
            $table->string('title');
            $table->text('objective');
            $table->text('description')->nullable();
            $table->text('deliverables')->nullable();
            $table->date('wanted_by')->nullable();
            $table->string('budget')->nullable();
            $table->string('priority')->default('normal'); // normal|alta|urgente
            $table->string('status')->default('enviada'); // enviada|en_revision|cotizada|aceptada|rechazada|cancelada
            $table->text('response')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('contract_template_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('terms_version_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind')->default('contrato'); // contrato|ficha_proyecto|orden_servicio
            $table->string('folio')->unique();
            $table->string('title');
            $table->string('status')->default('borrador'); // borrador|enviado|firmado|vigente|rechazado|cancelado
            $table->json('data')->nullable();

            // Documento tal como se le envió al cliente (base de todo lo demás).
            $table->string('source_path')->nullable();
            $table->char('source_sha256', 64)->nullable();
            $table->unsignedSmallInteger('source_pages')->nullable();

            // Firma del cliente.
            $table->string('signature_method')->nullable(); // trazo|pdf
            $table->string('signature_path')->nullable();
            $table->char('signature_sha256', 64)->nullable();
            $table->string('uploaded_pdf_path')->nullable();
            $table->char('uploaded_pdf_sha256', 64)->nullable();
            $table->json('identity_files')->nullable();
            $table->string('signed_path')->nullable();
            $table->char('signed_sha256', 64)->nullable();
            $table->foreignId('signer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('signer_name')->nullable();
            $table->string('signer_email')->nullable();
            $table->string('signer_ip', 45)->nullable();
            $table->string('signer_user_agent', 500)->nullable();
            $table->timestamp('signed_at')->nullable();

            // Código de un solo uso enviado al correo del firmante.
            $table->string('otp_hash')->nullable();
            $table->timestamp('otp_sent_at')->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->unsignedTinyInteger('otp_attempts')->default(0);
            $table->timestamp('otp_verified_at')->nullable();

            // Aceptación de CometaX y ejemplar final.
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('consultants')->nullOnDelete();
            $table->string('accepted_ip', 45)->nullable();
            $table->string('final_path')->nullable();
            $table->char('final_sha256', 64)->nullable();

            $table->timestamp('sent_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('consultants')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('project_requests', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('project_id')->constrained()->nullOnDelete();
        });

        // Bitácora: cada evento guarda el hash del anterior; alterar o borrar uno rompe la cadena.
        Schema::create('contract_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->string('actor_type'); // cliente|cometax|sistema|publico
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->json('details')->nullable();
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64);
            $table->timestamp('created_at', 6);
        });

        Schema::create('terms_acceptances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('terms_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('accepted_at');
            $table->timestamps();
            $table->unique(['terms_version_id', 'client_id']);
        });

        Schema::create('client_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('sender'); // cometax|cliente
            $table->foreignId('consultant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject')->nullable();
            $table->text('body');
            $table->timestamp('read_at')->nullable(); // leído por el otro lado
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
            $table->index(['client_id', 'created_at']);
        });

        Schema::create('staff_access_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultant_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->string('company')->nullable()->after('name');
            $table->string('interest')->nullable()->after('source');
            $table->text('message')->nullable()->after('interest');
            $table->timestamp('privacy_accepted_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('consultants')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropConstrainedForeignId('client_id');
            $table->dropColumn(['company', 'interest', 'message', 'privacy_accepted_at', 'ip', 'user_agent', 'reviewed_at']);
        });
        Schema::dropIfExists('staff_access_logs');
        Schema::dropIfExists('client_messages');
        Schema::dropIfExists('terms_acceptances');
        Schema::dropIfExists('contract_events');
        Schema::table('project_requests', fn (Blueprint $t) => $t->dropConstrainedForeignId('contract_id'));
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('project_requests');
        Schema::dropIfExists('terms_versions');
        Schema::dropIfExists('contract_templates');
    }
};
