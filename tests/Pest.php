<?php

declare(strict_types=1);

use App\Tests\Support\ApiTestCase;
use App\Tests\Support\IntegrationTestCase;

pest()->extend(IntegrationTestCase::class)->in('Integration');
pest()->extend(ApiTestCase::class)->in('Api');
