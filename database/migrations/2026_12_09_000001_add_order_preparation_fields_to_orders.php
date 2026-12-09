<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('preparation_status', 24)->default('not_started')->after('shipping_booked_at');
            $table->json('preparation_checklist')->nullable()->after('preparation_status');
            $table->unsignedInteger('package_weight_grams')->nullable()->after('preparation_checklist');
            $table->decimal('package_length_cm', 8, 2)->nullable()->after('package_weight_grams');
            $table->decimal('package_width_cm', 8, 2)->nullable()->after('package_length_cm');
            $table->decimal('package_height_cm', 8, 2)->nullable()->after('package_width_cm');
            $table->unsignedSmallInteger('package_count')->default(1)->after('package_height_cm');
            $table->text('preparation_notes')->nullable()->after('package_count');
            $table->timestamp('preparation_started_at')->nullable()->after('preparation_notes');
            $table->timestamp('preparation_ready_at')->nullable()->after('preparation_started_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'preparation_status', 'preparation_checklist', 'package_weight_grams',
                'package_length_cm', 'package_width_cm', 'package_height_cm', 'package_count',
                'preparation_notes', 'preparation_started_at', 'preparation_ready_at',
            ]);
        });
    }
};
