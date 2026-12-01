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
        Schema::table('clients', function (Blueprint $table) {
            $table->unique(['id', 'organization_id'], 'clients_id_organization_id_unique');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
            $table->foreign(['client_id', 'organization_id'])
                ->references(['id', 'organization_id'])
                ->on('clients')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropForeign(['client_id', 'organization_id']);
            $table->foreign('client_id', 'projects_client_id_foreign')
                ->references('id')
                ->on('clients')
                ->restrictOnDelete();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropUnique('clients_id_organization_id_unique');
        });
    }
};
