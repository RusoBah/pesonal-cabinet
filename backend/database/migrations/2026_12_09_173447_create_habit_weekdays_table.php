<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('habit_weekdays', function (Blueprint $table) {
            $table->foreignId('habit_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');

            $table->primary(['habit_id', 'weekday']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('habit_weekdays');
    }
};
