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

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;

class ParameterUserConstraintsTest extends TestCase
{
    use RefreshDatabase;
    use WithWorkbench;

    public function testUserConstraintsAreNotReplaced(): void
    {
        $this->get('/api/constrained_magazines?search=ab', ['accept' => 'application/ld+json'])->assertStatus(422);
        $this->get('/api/constrained_magazines', ['accept' => 'application/ld+json'])->assertStatus(422);
        $this->get('/api/constrained_magazines?search=abc', ['accept' => 'application/ld+json'])->assertStatus(200);

        // 1.5 passes the "gte:1" rule generated from the schema, but not the "integer" one of the parameter
        $this->get('/api/constrained_magazines?search=abc&issue=1.5', ['accept' => 'application/ld+json'])->assertStatus(422);
        $this->get('/api/constrained_magazines?search=abc&issue=2', ['accept' => 'application/ld+json'])->assertStatus(200);
    }
}
