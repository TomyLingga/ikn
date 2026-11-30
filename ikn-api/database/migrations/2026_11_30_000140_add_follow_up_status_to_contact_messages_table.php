<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Status tindak lanjut pesan kontak (new|in_progress|done) di samping read_at. Pesan lama: sudah dibaca = done,
// belum dibaca = new.
class AddFollowUpStatusToContactMessagesTable extends Migration
{
    public function up()
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('status', 16)->default('new')->index();
            $table->text('status_note')->nullable();
            $table->timestampTz('status_changed_at')->nullable();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('contact_messages')->whereNotNull('read_at')->update(['status' => 'done']);
        DB::table('contact_messages')->whereNull('read_at')->update(['status' => 'new']);
    }

    public function down()
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('status_changed_by');
            $table->dropIndex(['status']);
            $table->dropColumn(['status', 'status_note', 'status_changed_at']);
        });
    }
}
