<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_riders', function (Blueprint $table) {

            $table->boolean('arrival_notification_sent')
                ->default(false)
                ->after('estimated_pickup_time');
        });
    }

    public function down(): void
    {
        Schema::table('trip_riders', function (Blueprint $table) {

            $table->dropColumn('arrival_notification_sent');
        });
    }
};