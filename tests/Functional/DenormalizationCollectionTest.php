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

namespace ApiPlatform\Tests\Functional;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\DenormalizationCollectionResource;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints\Type;

final class DenormalizationCollectionTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [DenormalizationCollectionResource::class];
    }

    #[DataProvider('provideNonArrayValues')]
    public function testCollectNonArrayValueReportsPathAndExpectedType(mixed $value): void
    {
        $response = static::createClient()->request('POST', '/denormalization_collection_resources_collect', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => ['items' => $value],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame([[
            'propertyPath' => 'items',
            'message' => 'This value should be of type array.',
            'code' => (string) Type::INVALID_TYPE_ERROR,
        ]], $response->toArray(false)['violations'] ?? null);
    }

    public static function provideNonArrayValues(): iterable
    {
        yield 'string' => ['foo'];
        yield 'null' => [null];
    }

    public function testNonArrayValueOnConstrainedPropertyProduces422(): void
    {
        $response = static::createClient()->request('POST', '/denormalization_collection_resources', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => ['constrainedItems' => 'foo'],
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame([[
            'propertyPath' => 'constrainedItems',
            'message' => 'This value should be of type array.',
            'code' => (string) Type::INVALID_TYPE_ERROR,
        ]], $response->toArray(false)['violations'] ?? null);
    }

    public function testNonArrayValueOnUnconstrainedPropertyProduces400(): void
    {
        $response = static::createClient()->request('POST', '/denormalization_collection_resources', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => ['items' => 'foo'],
        ]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('The type of the "items" attribute must be "array", "string" given.', $response->toArray(false)['detail'] ?? null);
    }

    public function testNonArrayValueFallsBackToOtherUnionMember(): void
    {
        $response = static::createClient()->request('POST', '/denormalization_collection_resources_collect', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'json' => ['itemsOrString' => 'foo'],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('foo', $response->toArray()['itemsOrString'] ?? null);
    }
}
