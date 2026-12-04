<?php

namespace App\Console\Commands;

use Database\Seeders\PublicDemoExperienceSeeder;
use Illuminate\Console\Command;

class SeedPublicDemoExperience extends Command
{
    protected $signature = 'edlink:seed-public-demo-experience';

    protected $description = 'Populate existing public demo schools with synthetic schedules, attendance, finance and activities';

    public function handle(): int
    {
        (new PublicDemoExperienceSeeder)->setContainer($this->laravel)->setCommand($this)->run();

        return self::SUCCESS;
    }
}
