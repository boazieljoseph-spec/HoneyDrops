<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devotion_translations', function (Blueprint $table) {
            $table->id();
            $table->date('devotion_date');
            $table->string('language_code', 10);
            $table->text('read_verse')->nullable();
            $table->text('title')->nullable();
            $table->text('verse')->nullable();
            $table->string('source', 16)->default('admin'); // legacy | admin | import
            $table->timestamps();

            $table->unique(['devotion_date', 'language_code']);
            $table->index(['language_code', 'devotion_date']);

            $table->foreign('language_code')
                ->references('code')->on('languages')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devotion_translations');
    }
};
