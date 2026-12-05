<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run on the Laravel application test case against the real
| Postgres test database, refreshed per test.
|
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
