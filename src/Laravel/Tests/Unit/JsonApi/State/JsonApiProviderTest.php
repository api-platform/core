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

namespace ApiPlatform\Laravel\Tests\Unit\JsonApi\State;

use ApiPlatform\Laravel\JsonApi\State\JsonApiProvider;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\State\ProviderInterface;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class JsonApiProviderTest extends TestCase
{
    public function testProvideMergesFlatPaginationWithBracketPage(): void
    {
        $request = Request::create('/books', 'GET', ['itemsPerPage' => '5', 'page' => ['page' => '3']]);
        $request->setRequestFormat('jsonapi');

        $provider = new JsonApiProvider($this->createStub(ProviderInterface::class));
        $provider->provide(new GetCollection(), [], ['request' => $request]);

        $this->assertSame(['page' => '3', 'itemsPerPage' => '5'], $request->attributes->get('_api_filters'));
    }

    public function testProvideLeavesFlatParametersToTheReadProvider(): void
    {
        $request = Request::create('/books', 'GET', ['foo' => 'bar', 'page' => '2']);
        $request->setRequestFormat('jsonapi');

        $provider = new JsonApiProvider($this->createStub(ProviderInterface::class));
        $provider->provide(new GetCollection(), [], ['request' => $request]);

        $this->assertNull($request->attributes->get('_api_filters'));
    }
}
