<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_order_diagnostics')) {
            if (Schema::hasColumn('service_order_diagnostics', 'recommended_solutions')
                && ! Schema::hasColumn('service_order_diagnostics', 'recommended_solution')) {
                Schema::table('service_order_diagnostics', function (Blueprint $table) {
                    $table->renameColumn('recommended_solutions', 'recommended_solution');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('service_order_diagnostics')) {
            if (Schema::hasColumn('service_order_diagnostics', 'recommended_solution')
                && ! Schema::hasColumn('service_order_diagnostics', 'recommended_solutions')) {
                Schema::table('service_order_diagnostics', function (Blueprint $table) {
                    $table->renameColumn('recommended_solution', 'recommended_solutions');
                });
            }
        }
    }
};
