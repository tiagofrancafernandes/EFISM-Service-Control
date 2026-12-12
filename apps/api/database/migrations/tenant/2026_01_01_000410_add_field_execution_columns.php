<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class() extends Migration {
    public function up(): void
    {
        Schema::table('attachments', static function (Blueprint $table): void {
            $table->string('kind', 30)->nullable()->after('uploaded_by')->index();
        });

        Schema::table('service_orders', static function (Blueprint $table): void {
            $table->string('client_signer_name', 150)->nullable()->after('client_signature_path');
            $table->timestamp('client_signed_at')->nullable()->after('client_signer_name');
            $table->string('report_pdf_path', 500)->nullable()->after('client_signed_at');
            $table->timestamp('report_pdf_generated_at')->nullable()->after('report_pdf_path');
        });
    }

    public function down(): void
    {
        Schema::table('service_orders', static function (Blueprint $table): void {
            $table->dropColumn(['client_signer_name', 'client_signed_at', 'report_pdf_path', 'report_pdf_generated_at']);
        });

        Schema::table('attachments', static function (Blueprint $table): void {
            $table->dropColumn('kind');
        });
    }
};
