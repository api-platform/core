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

namespace ApiPlatform\Laravel\Tests;

use ApiPlatform\Laravel\Test\ApiTestAssertionsTrait;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AlternateResourceRedirectTest extends TestCase
{
    use ApiTestAssertionsTrait;
    use RefreshDatabase;
    use WithWorkbench;

    /**
     * @return iterable<array{int}>
     */
    public static function redirectStatuses(): iterable
    {
        yield [301];
        yield [302];
        yield [307];
        yield [308];
    }

    #[DataProvider('redirectStatuses')]
    public function testRedirectsToTheCanonicalIri(int $status): void
    {
        $response = $this->get("/api/redirect_targets_$status/1", ['accept' => 'application/ld+json']);

        $response->assertStatus($status);
        $response->assertHeader('Location', '/api/redirect_targets/1');
        $response->assertJsonFragment(['@id' => '/api/redirect_targets/1']);
    }
}
