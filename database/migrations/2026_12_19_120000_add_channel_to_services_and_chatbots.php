<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Canal de cada agente: web (widget embebido), whatsapp o voice.
 * - services.channel: qué tipo de agente vende cada servicio.
 * - chatbots.service_id / channel: de qué servicio salió cada chatbot.
 * - chatbots.channel_config: ajustes propios del canal (WhatsApp, voz).
 * - chatbots.usoEmojis pasa de booleano a texto: el panel envía "Sí", "No" o
 *   "Que los decida según contexto", que no cabían en una columna booleana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('channel', 20)->default('web')->after('slug');
        });

        Schema::table('chatbots', function (Blueprint $table) {
            $table->unsignedBigInteger('service_id')->nullable()->after('user_id');
            $table->string('channel', 20)->default('web')->after('service_id');
            $table->json('channel_config')->nullable()->after('tamanoWidget');

            $table->foreign('service_id')->references('id')->on('services')->nullOnDelete();
        });

        Schema::table('chatbots', function (Blueprint $table) {
            $table->string('usoEmojis', 40)->nullable()->default('Que los decida según contexto')->change();
        });
        DB::table('chatbots')->where('usoEmojis', '1')->update(['usoEmojis' => 'Sí']);
        DB::table('chatbots')->where('usoEmojis', '0')->update(['usoEmojis' => 'No']);
    }

    public function down(): void
    {
        DB::table('chatbots')->where('usoEmojis', 'No')->update(['usoEmojis' => '0']);
        DB::table('chatbots')->where('usoEmojis', '!=', '0')->update(['usoEmojis' => '1']);
        Schema::table('chatbots', function (Blueprint $table) {
            $table->boolean('usoEmojis')->default(true)->change();
        });

        Schema::table('chatbots', function (Blueprint $table) {
            $table->dropForeign(['service_id']);
            $table->dropColumn(['service_id', 'channel', 'channel_config']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
    }
};
