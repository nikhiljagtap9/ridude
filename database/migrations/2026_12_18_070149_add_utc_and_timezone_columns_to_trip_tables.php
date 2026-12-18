<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_riders', function (Blueprint $table) {

            $table->dateTime('requested_trip_utc')
                ->nullable()
                ->after('requested_trip_date');

            $table->string('timezone', 100)
                ->nullable()
                ->after('requested_trip_utc');

            $table->index(
                'requested_trip_utc'
            );
        });


        Schema::table('trips', function (Blueprint $table) {

            $table->dateTime('departure_utc')
                ->nullable()
                ->after('departure_time');

            $table->string('timezone', 100)
                ->nullable()
                ->after('departure_utc');

            $table->index(
                'departure_utc'
            );
        });
    }


    public function down(): void
    {
        Schema::table('trip_riders', function (Blueprint $table) {

            $table->dropIndex([
                'requested_trip_utc'
            ]);

            $table->dropColumn([
                'requested_trip_utc',
                'timezone',
            ]);
        });


        Schema::table('trips', function (Blueprint $table) {

            $table->dropIndex([
                'departure_utc'
            ]);

            $table->dropColumn([
                'departure_utc',
                'timezone',
            ]);
        });
    }
};