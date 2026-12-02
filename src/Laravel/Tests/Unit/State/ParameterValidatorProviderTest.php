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

namespace ApiPlatform\Laravel\Tests\Unit\State;

use ApiPlatform\Laravel\ApiResource\ValidationError;
use ApiPlatform\Laravel\State\ParameterValidatorProvider;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\State\ProviderInterface;
use Illuminate\Http\Request;
use Orchestra\Testbench\TestCase;

final class ParameterValidatorProviderTest extends TestCase
{
    public function testStringKeysAreRulesOfNestedValues(): void
    {
        $operation = new GetCollection(parameters: [
            'date' => new QueryParameter(key: 'date', constraints: ['array', 'gt' => 'string']),
        ]);
        $provider = new ParameterValidatorProvider($this->createStub(ProviderInterface::class));

        $this->assertNull($provider->provide($operation, [], ['request' => new Request(['date' => ['gt' => '2024-01-01']])]));

        try {
            $provider->provide($operation, [], ['request' => new Request(['date' => ['gt' => ['2024-01-01']]])]);
            $this->fail('The nested value should be validated.');
        } catch (ValidationError $e) {
            $this->assertSame([['propertyPath' => 'date.gt', 'message' => 'The date.gt field must be a string.']], $e->getViolations());
        }
    }
}
