<?php

declare(strict_types=1);

use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Pest PHP Bootstrap
|--------------------------------------------------------------------------
|
| This file configures which base TestCase applies to each test directory.
| Feature and Arch tests use the full Laravel application TestCase.
| Unit tests also use the Laravel TestCase so Crypt, DB and other facades
| are available via the application container.
|
*/

uses(TestCase::class)->in('Feature');
uses(TestCase::class)->in('Arch');
uses(TestCase::class)->in('Unit');
