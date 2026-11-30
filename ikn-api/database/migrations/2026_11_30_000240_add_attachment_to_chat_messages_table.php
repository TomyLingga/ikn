<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lampiran chat (ASUMSI A-104): satu berkas (gambar jpg/png/webp atau PDF) per pesan, disk private.
// Berkas tidak dihapus saat pesan ditarik; API hanya berhenti menampilkannya ke lawan bicara.
class AddAttachmentToChatMessagesTable extends Migration
{
    public function up()
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->foreignId('attachment_media_id')->nullable()->after('context')->constrained('media')->nullOnDelete();
        });
    }

    public function down()
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attachment_media_id');
        });
    }
}
