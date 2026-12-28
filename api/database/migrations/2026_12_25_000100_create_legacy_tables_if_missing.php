<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The old site tables stay exactly as they are. On the live database they
     * already exist, so this migration does nothing. On a fresh database or in
     * tests it creates the same columns so the app can run.
     *
     * Uses the Schema builder (not raw MySQL DDL) so the same migration runs
     * on MySQL, MariaDB and SQLite.
     */
    public function up(): void
    {
        if (! Schema::hasTable('daily_devotion')) {
            Schema::create('daily_devotion', function (Blueprint $table) {
                $table->increments('id');
                $table->date('date');
                $table->string('month', 3);
                $table->unsignedSmallInteger('year');
                $table->text('read_verse');
                $table->text('title');
                $table->text('verse');
                $table->text('paragraph_1');
                $table->text('paragraph_2');
                $table->text('prayer');
            });
        }

        if (! Schema::hasTable('editors_message')) {
            Schema::create('editors_message', function (Blueprint $table) {
                $table->char('month_year', 7);
                $table->text('content');
            });
        }
    }

    /**
     * Never drop the legacy tables here: they hold the original content.
     */
    public function down(): void
    {
        //
    }
};