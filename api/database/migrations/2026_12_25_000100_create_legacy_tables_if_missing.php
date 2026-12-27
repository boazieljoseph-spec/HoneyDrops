<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The old site tables stay exactly as they are. On the live database they
     * already exist, so this migration does nothing. On a fresh database or in
     * tests it creates the same columns so the app can run.
     */
    public function up(): void
    {
        if (! Schema::hasTable('daily_devotion')) {
            DB::statement(<<<'SQL'
                CREATE TABLE `daily_devotion` (
                  `id` int(11) NOT NULL AUTO_INCREMENT,
                  `date` date NOT NULL,
                  `month` varchar(3) NOT NULL,
                  `year` year(4) NOT NULL,
                  `read_verse` text NOT NULL,
                  `title` text NOT NULL,
                  `verse` text NOT NULL,
                  `paragraph_1` text NOT NULL,
                  `paragraph_2` text NOT NULL,
                  `prayer` text NOT NULL,
                  PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                SQL);
        }

        if (! Schema::hasTable('editors_message')) {
            DB::statement(<<<'SQL'
                CREATE TABLE `editors_message` (
                  `month_year` char(7) NOT NULL,
                  `content` text NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                SQL);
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
