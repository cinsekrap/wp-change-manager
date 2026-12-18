<?php

namespace App\Console\Commands;

use App\Models\SiteGroup;
use App\Services\DriftTickets;
use Illuminate\Console\Command;

class CheckDrift extends Command
{
    protected $signature = 'sites:drift-check';

    protected $description = 'Open a request for each shared need whose shared sections have started to differ between websites';

    public function handle(DriftTickets $tickets): int
    {
        foreach (SiteGroup::all() as $group) {
            $opened = $tickets->check($group);
            $this->info("{$group->name}: {$opened} ".str('request')->plural($opened).' opened.');
        }

        return self::SUCCESS;
    }
}
