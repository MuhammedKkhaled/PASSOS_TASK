<?php

namespace App\Providers;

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
    public array $bindings = [];
}
