<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('editors_message_translations', function (Blueprint $table) {
            $table->id();
            $table->string('month_year', 7); // MONYYYY, e.g. DEC2026
            $table->string('language_code', 10);
            $table->string('title', 255)->nullable();
            $table->text('quote')->nullable();
            $table->string('quote_reference', 120)->nullable();
            $table->longText('content');
            $table->string('source', 16)->default('admin'); // legacy | admin | import
            $table->timestamps();

            $table->unique(['month_year', 'language_code']);
            $table->index(['language_code', 'month_year']);

            $table->foreign('language_code')
                ->references('code')->on('languages')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('editors_message_translations');
    }
};
