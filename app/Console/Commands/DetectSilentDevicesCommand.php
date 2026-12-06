<?php

namespace App\Console\Commands;

use App\Services\SilentDeviceDetector;
use Illuminate\Console\Command;

class DetectSilentDevicesCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'devices:detect-silent';

    /**
     * @var string
     */
    protected $description = 'Raise one device_silent alert for each device that stopped reporting';

    public function handle(SilentDeviceDetector $detector): int
    {
        $raised = $detector->detect();

        $this->components->info("Raised {$raised} silent-device alert(s).");

        return self::SUCCESS;
    }
}
