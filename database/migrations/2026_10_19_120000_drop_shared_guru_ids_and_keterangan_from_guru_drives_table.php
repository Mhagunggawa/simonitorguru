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
        if (Schema::hasTable('guru_drives')) {
            Schema::table('guru_drives', function (Blueprint $table) {
                if (Schema::hasColumn('guru_drives', 'shared_guru_ids')) {
                    $table->dropColumn('shared_guru_ids');
                }

                if (Schema::hasColumn('guru_drives', 'keterangan')) {
                    $table->dropColumn('keterangan');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
