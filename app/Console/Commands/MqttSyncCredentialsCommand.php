<?php

namespace App\Console\Commands;

use App\Services\MqttDeviceCredentials;
use Illuminate\Console\Command;

class MqttSyncCredentialsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'mqtt:sync-credentials';

    /**
     * @var string
     */
    protected $description = 'Write the broker password file for every active device';

    public function handle(MqttDeviceCredentials $credentials): int
    {
        $path = (string) config('ingestion.mqtt.device_credentials_file');
        $count = $credentials->writePasswordFile($path);

        $this->components->info("Wrote MQTT credentials for {$count} active device(s) to [{$path}]. The broker reloads them within a few seconds.");

        return self::SUCCESS;
    }
}
