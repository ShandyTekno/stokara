<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->decimal('discount_amount', 15, 2)->default(0)->after('total_amount');
            $table->string('status', 20)->default('completed')->after('notes');
            $table->string('void_reason', 255)->nullable()->after('status');
            $table->foreignId('void_requested_by')->nullable()->after('void_reason')->constrained('users')->nullOnDelete();
            $table->foreignId('void_approved_by')->nullable()->after('void_requested_by')->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable()->after('void_approved_by');

            $table->index(['store_id', 'status'], 'sales_store_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex('sales_store_status_idx');
            $table->dropConstrainedForeignId('void_approved_by');
            $table->dropConstrainedForeignId('void_requested_by');
            $table->dropColumn([
                'discount_amount',
                'status',
                'void_reason',
                'voided_at',
            ]);
        });
    }
};
