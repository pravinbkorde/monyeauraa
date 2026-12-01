<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/catalog.json');
        if (!is_file($path)) {
            return;
        }

        $catalog = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($catalog) {
            foreach ($catalog as $table => $rows) {
                foreach ($rows as $row) {
                    foreach (['created_at', 'updated_at'] as $field) {
                        if (isset($row[$field])) {
                            $row[$field] = Carbon::parse($row[$field])->toDateTimeString();
                        }
                    }
                    DB::table($table)->insertOrIgnore($row);
                }
            }
        });
    }
}

