<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uploads', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 36)->unique();
            $table->string('kind', 20)->default('devotions'); // devotions | editors_message
            $table->string('disk', 32)->default('local');
            $table->string('path', 255); // relative path only, never a full URL
            $table->string('original_name', 255);
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->string('sha256', 64);
            $table->string('language_code', 10)->nullable();
            $table->unsignedTinyInteger('month')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('status', 16)->default('extracted'); // extracted | imported | failed
            $table->longText('extracted')->nullable(); // parsed JSON payload
            $table->json('warnings')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('sha256');
            $table->index('kind');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uploads');
    }
};
