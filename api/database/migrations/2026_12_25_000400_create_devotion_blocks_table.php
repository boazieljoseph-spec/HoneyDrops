<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devotion_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('translation_id')
                ->constrained('devotion_translations')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('type', 16)->default('paragraph'); // paragraph | prayer | heading
            $table->mediumText('body');

            $table->unique(['translation_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devotion_blocks');
    }
};
