<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Constancia de los clientes eliminados: quiénes fueron y qué usaron.
     * Sin claves foráneas a propósito, para que no se borre con la cuenta.
     */
    public function up(): void
    {
        Schema::create('deleted_clients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('original_user_id')->index();
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone_number', 20)->nullable();
            $table->dateTime('registered_at')->nullable();
            $table->dateTime('email_verified_at')->nullable();
            $table->dateTime('last_activity_at')->nullable();
            $table->unsignedInteger('agents_count')->default(0);
            $table->unsignedInteger('conversations_count')->default(0);
            $table->unsignedBigInteger('tokens_used')->default(0);
            $table->json('summary');
            $table->string('reason', 500);
            $table->unsignedBigInteger('deleted_by_id');
            $table->string('deleted_by_name');
            $table->string('deleted_by_email');
            $table->string('deleted_from_ip', 45)->nullable();
            $table->dateTime('deleted_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deleted_clients');
    }
};
