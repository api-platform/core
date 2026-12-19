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

namespace ApiPlatform\Tests\Functional\Parameters;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\NativeTypeParameter;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class NativeTypeParameterTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [NativeTypeParameter::class];
    }

    #[DataProvider('provideInvalidValues')]
    public function testValueOfAnotherTypeIsInvalid(string $query, string $message): void
    {
        $response = self::createClient()->request('GET', 'native_type_parameters?'.$query);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame($message, $response->toArray(false)['detail']);
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function provideInvalidValues(): iterable
    {
        yield ['quantity=many', 'quantity: This value should be of type integer.'];
        yield ['quantity=1.5', 'quantity: This value should be of type integer.'];
        yield ['quantity=99999999999999999999', 'quantity: This value should be of type integer.'];
        yield ['quantity[]=1&quantity[]=many', 'quantity: This value should be of type integer.'];
        yield ['ratio=half', 'ratio: This value should be of type float.'];
        yield ['active=maybe', 'active: This value should be of type boolean.'];
        yield ['count=', 'count: This value should be of type integer.'];
        yield ['count[]=1&count[]=2', 'count: This value should be of type integer.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('provideValidValues')]
    public function testValueIsCast(string $query, array $values): void
    {
        $response = self::createClient()->request('GET', 'native_type_parameters?'.$query);

        $this->assertResponseIsSuccessful();
        $this->assertSame($values, $response->toArray()['hydra:member'][0]['values']);
    }

    public function testOpenApiTypeIsTheNativeType(): void
    {
        $response = self::createClient()->request('GET', '/docs', [
            'headers' => ['Accept' => 'application/vnd.openapi+json'],
        ]);

        $this->assertResponseIsSuccessful();
        $parameters = array_column($response->toArray()['paths']['/native_type_parameters']['get']['parameters'], 'schema', 'name');
        $this->assertSame(['type' => 'integer'], $parameters['quantity']);
        $this->assertSame(['type' => 'number'], $parameters['ratio']);
        $this->assertSame(['type' => 'boolean'], $parameters['active']);
    }

    /**
     * @return iterable<array{string, array<string, mixed>}>
     */
    public static function provideValidValues(): iterable
    {
        yield ['quantity=2&ratio=0.5&active=false', ['quantity' => 2, 'ratio' => 0.5, 'active' => false]];
        yield ['quantity[]=1&quantity[]=2', ['quantity' => [1, 2]]];
        yield ['quantity=&ratio=&active=', ['quantity' => '', 'ratio' => '', 'active' => '']];
        yield ['custom=abc', ['custom' => 'code-abc']];
    }
}
