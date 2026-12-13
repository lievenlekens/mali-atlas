<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Brand::firstOrCreate(['slug' => 'biedmee'], [
            'name' => 'Biedmee.be',
            'from_name' => 'Biedmee.be',
            'from_email' => 'sanne@biedmee.be',
            'website_url' => 'https://www.biedmee.be',
            'company_details' => "Biedmee.be is een merk van Mali Media Group",
            'utm_source' => 'nieuwsbrief',
            'primary_color' => '#013047',
            'inactive_min_days' => 7,
            'inactive_after_days' => 180,
            'requires_approval' => true,
        ]);
    }
}
