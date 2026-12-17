<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rider_blocked_drivers', function (Blueprint $table) {

            $table->id();

            $table->unsignedBigInteger('rider_id');
            $table->unsignedBigInteger('driver_id');

            $table->text('reason')
                ->nullable();

            $table->timestamps();

            $table->unique([
                'rider_id',
                'driver_id'
            ]);

            $table->foreign('rider_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('driver_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'rider_blocked_drivers'
        );
    }
};