<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refund_requests', function (Blueprint $table): void {
            $table->string('return_status', 30)->default('not_required')->after('status');
            $table->timestamp('return_received_at')->nullable();
            $table->timestamp('return_inspected_at')->nullable();
            $table->foreignId('return_inspected_by')->nullable()->after('return_inspected_at')->constrained('users')->nullOnDelete();
            $table->text('return_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('refund_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('return_inspected_by');
            $table->dropColumn(['return_status', 'return_received_at', 'return_inspected_at', 'return_notes']);
        });
    }
};
