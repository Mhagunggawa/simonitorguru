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
        if (! Schema::hasTable('guru_drives')) {
            Schema::create('guru_drives', function (Blueprint $table) {
                $table->id();
                $table->foreignId('guru_id')->constrained('users')->cascadeOnDelete();
                $table->text('google_drive_url')->nullable();
                $table->boolean('share_to_guru')->default(true);
                $table->boolean('share_to_observer')->default(true);
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('guru_drives');
    }
};
