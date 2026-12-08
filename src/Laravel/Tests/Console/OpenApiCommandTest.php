<?php

/*
 * This file is part of the API Platform project.
 *
 * (c) Kévin Dunglas <dunglas@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ApiPlatform\Laravel\Tests\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;

class OpenApiCommandTest extends TestCase
{
    use WithWorkbench;

    public function testItExportsOpenApi32ByDefault(): void
    {
        $this->assertSame(Command::SUCCESS, Artisan::call('api:openapi:export'));

        $document = json_decode(Artisan::output(), true, flags: \JSON_THROW_ON_ERROR);

        $this->assertSame('3.2.0', $document['openapi']);
    }

    public function testItExportsOpenApi30WhenSpecVersionIsGiven(): void
    {
        $this->assertSame(Command::SUCCESS, Artisan::call('api:openapi:export', ['--spec-version' => '3.0.0']));

        $document = json_decode(Artisan::output(), true, flags: \JSON_THROW_ON_ERROR);

        $this->assertSame('3.0.0', $document['openapi']);
        $this->assertArrayNotHasKey('jsonSchemaDialect', $document);
        $this->assertArrayNotHasKey('webhooks', $document);
    }
}
