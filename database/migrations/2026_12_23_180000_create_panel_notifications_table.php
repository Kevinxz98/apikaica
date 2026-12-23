<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Avisos de la campanita del panel. */
    public function up(): void
    {
        Schema::create('panel_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('title', 120);
            $table->string('body', 1000);
            $table->string('link')->nullable();
            // Administrador que lo escribió; vacío en los automáticos. Sin clave foránea: se conserva si se va.
            $table->unsignedBigInteger('sender_id')->nullable();
            $table->boolean('emailed')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_notifications');
    }
};
