<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('multibank_transactions')) {
            return;
        }

        Schema::table('multibank_transactions', function (Blueprint $table) {
            if (!Schema::hasColumn('multibank_transactions', 'submitted_amount')) {
                $table->decimal('submitted_amount', 12, 2)->nullable()->after('amount');
            }
            if (!Schema::hasColumn('multibank_transactions', 'invoice_total')) {
                $table->decimal('invoice_total', 12, 2)->nullable()->after('submitted_amount');
            }
            if (!Schema::hasColumn('multibank_transactions', 'is_partial')) {
                $table->boolean('is_partial')->default(false)->after('currency')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('multibank_transactions')) {
            return;
        }

        Schema::table('multibank_transactions', function (Blueprint $table) {
            $cols = [];
            foreach (['submitted_amount', 'invoice_total', 'is_partial'] as $col) {
                if (Schema::hasColumn('multibank_transactions', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
