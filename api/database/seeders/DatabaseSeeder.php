<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Language;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ((array) config('honey.languages') as $language) {
            Language::updateOrCreate(['code' => $language['code']], $language + ['is_active' => true]);
        }

        Setting::firstOrCreate(['name' => 'data_version'], ['value' => '1']);

        AdminUser::firstOrCreate(
            ['email' => strtolower((string) config('honey.admin.email'))],
            ['name' => (string) config('honey.admin.name'), 'password' => (string) config('honey.admin.password')]
        );
    }
}
