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
        Schema::table('lc_contacts', function (Blueprint $table) {
            // One contact per account (FR-020, spec 005). Account-less
            // contacts keep their null links unconstrained (MySQL unique
            // semantics allow multiple nulls).
            $table->unique('user_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lc_contacts', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
        });
    }
};
