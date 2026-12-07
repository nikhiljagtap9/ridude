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
        Schema::table('trips', function (Blueprint $table) {

            /*
            * Foreign key for driver_id needs its own index
            * before removing the composite unique index.
            */
            $table->index(
                'driver_id',
                'trips_driver_id_index'
            );
        });


        Schema::table('trips', function (Blueprint $table) {

            $table->dropUnique(
                'driver_trip_direction_unique'
            );
        });
    }


    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {

            $table->unique(
                [
                    'driver_id',
                    'trip_date',
                    'direction',
                ],
                'driver_trip_direction_unique'
            );
        });


        Schema::table('trips', function (Blueprint $table) {

            $table->dropIndex(
                'trips_driver_id_index'
            );
        });
    }
};
