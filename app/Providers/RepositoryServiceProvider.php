<?php

namespace App\Providers;

use App\Repositories\Contracts\AlertRepositoryInterface;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Repositories\Contracts\ReadingRepositoryInterface;
use App\Repositories\Eloquent\AlertRepository;
use App\Repositories\Eloquent\DeviceRepository;
use App\Repositories\Eloquent\ReadingRepository;
use App\Repositories\Redis\DeviceStateRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Binds each repository interface in App\Repositories\Contracts to its
 * implementation. Entries are added as the repositories are built.
 */
class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        AlertRepositoryInterface::class => AlertRepository::class,
        DeviceRepositoryInterface::class => DeviceRepository::class,
        DeviceStateRepositoryInterface::class => DeviceStateRepository::class,
        ReadingRepositoryInterface::class => ReadingRepository::class,
    ];
}
