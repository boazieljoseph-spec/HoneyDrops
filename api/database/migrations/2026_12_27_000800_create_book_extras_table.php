<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_extras', function (Blueprint $table) {
            $table->id();
            $table->string('month_year', 7); // MONYYYY, e.g. DEC2026
            $table->string('language_code', 10);
            $table->string('kind', 12); // cover | back
            $table->string('verse', 500)->nullable();
            $table->string('verse_reference', 150)->nullable();
            $table->string('title', 255)->nullable();
            $table->text('message')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->timestamps();

            $table->unique(['month_year', 'language_code', 'kind']);
            $table->index(['language_code', 'month_year']);

            $table->foreign('language_code')
                ->references('code')->on('languages')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_extras');
    }
};
