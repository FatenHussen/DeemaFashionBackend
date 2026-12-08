<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('owner_name')->nullable()->change();
            $table->date('contract_date')->nullable()->change();
            $table->string('contract_number')->nullable()->change();
            $table->integer('contract_duration_months')->nullable()->change();
        });

        // Empty shop create has no email. The column was NOT NULL.
        Schema::table('shops', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('vendors', function (Blueprint $table) {
            $table->integer('contract_duration_months')->nullable(false)->change();
            $table->string('contract_number')->nullable(false)->change();
            $table->date('contract_date')->nullable(false)->change();
            $table->string('owner_name')->nullable(false)->change();
        });
    }
};
