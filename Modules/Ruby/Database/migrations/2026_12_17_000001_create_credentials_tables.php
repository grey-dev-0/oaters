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
        // Credential types: the four fixed system types (key != null) plus the
        // structure for future tenant-defined ones (key = null) - names live in
        // the locale table (the r_degrees pattern).
        Schema::create('r_credential_types', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key', 32)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('r_credential_type_locales', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('credential_type_id');
            $table->foreign('credential_type_id')->references('id')->on('r_credential_types')->onUpdate('cascade')->onDelete('cascade');
            $table->string('locale', 2);
            $table->string('name');
        });

        // The credential extension of r_documents (the user's design, the
        // r_applicants precedent): the non-auto-increment primary key IS the
        // foreign key to the document it extends - a credential cannot exist
        // without its document and dies with it (cascade). The type FK is
        // restricted: a referenced type can never be deleted away.
        Schema::create('r_credentials', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->foreign('id')->references('id')->on('r_documents')->onUpdate('cascade')->onDelete('cascade');
            $table->unsignedInteger('credential_type_id');
            $table->foreign('credential_type_id')->references('id')->on('r_credential_types')->onUpdate('cascade')->onDelete('restrict');
            $table->date('starts_at');
            $table->date('ends_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('r_credentials');
        Schema::dropIfExists('r_credential_type_locales');
        Schema::dropIfExists('r_credential_types');
    }
};
