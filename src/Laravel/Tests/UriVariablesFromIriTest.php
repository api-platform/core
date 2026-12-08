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

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\UriVariablesFromIriInterface;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;

class UriVariablesFromIriTest extends TestCase
{
    use WithWorkbench;

    public function testGetUriVariablesFromIri(): void
    {
        $this->assertSame(['id' => 1], $this->app->make(UriVariablesFromIriInterface::class)->getUriVariablesFromIri('/api/authors/1'));
    }

    public function testGetUriVariablesFromCollectionIri(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The iri "/api/authors" references a collection not an item.');

        $this->app->make(UriVariablesFromIriInterface::class)->getUriVariablesFromIri('/api/authors');
    }

    public function testGetUriVariablesFromUnknownIri(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No route matches "/api/does_not_exist/1".');

        $this->app->make(UriVariablesFromIriInterface::class)->getUriVariablesFromIri('/api/does_not_exist/1');
    }
}
