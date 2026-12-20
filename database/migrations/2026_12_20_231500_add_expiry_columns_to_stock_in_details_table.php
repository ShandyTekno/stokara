<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_in_details', function (Blueprint $table): void {
            $table->date('expires_at')->nullable()->after('subtotal');
            $table->timestamp('expiry_resolved_at')->nullable()->after('expires_at');
            $table->string('expiry_resolution', 30)->nullable()->after('expiry_resolved_at');
            $table->unsignedInteger('expiry_disposed_qty')->default(0)->after('expiry_resolution');

            $table->index(['store_id', 'expires_at', 'expiry_resolved_at'], 'stock_in_details_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::table('stock_in_details', function (Blueprint $table): void {
            $table->dropIndex('stock_in_details_expiry_idx');
            $table->dropColumn([
                'expires_at',
                'expiry_resolved_at',
                'expiry_resolution',
                'expiry_disposed_qty',
            ]);
        });
    }
};
