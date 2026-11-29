<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Produksi: jalankan `db:seed --class=ProductionSeeder` (T1-13); seeder demo hanya di local/testing.
        $this->call(NotificationTemplateSeeder::class);

        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoSeeder::class);
        }
    }
}
