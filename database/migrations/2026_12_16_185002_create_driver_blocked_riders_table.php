<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_blocked_riders', function (Blueprint $table) {

            $table->id();

            $table->unsignedBigInteger('driver_id');
            $table->unsignedBigInteger('rider_id');

            $table->text('reason')
                ->nullable();

            $table->timestamps();

            $table->unique([
                'driver_id',
                'rider_id',
            ]);

            $table->foreign('driver_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();

            $table->foreign('rider_id')
                ->references('id')
                ->on('users')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'driver_blocked_riders'
        );
    }
};