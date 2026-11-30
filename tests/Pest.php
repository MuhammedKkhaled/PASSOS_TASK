<?php

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run on the Laravel application test case. Database-backed
| tests should add `->use(RefreshDatabase::class)` here once models exist.
|
*/

pest()->extend(TestCase::class)->in('Feature');
