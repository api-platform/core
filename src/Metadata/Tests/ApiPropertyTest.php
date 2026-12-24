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

namespace ApiPlatform\Metadata\Tests;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\MaxDepth;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Serializer\Attribute\SerializedPath;

final class ApiPropertyTest extends TestCase
{
    public function testWithSerializeWrapsASingleAttribute(): void
    {
        $groups = new Groups(['read']);

        $this->assertSame([$groups], (new ApiProperty())->withSerialize($groups)->getSerialize());
        $this->assertSame((new ApiProperty(serialize: $groups))->getSerialize(), (new ApiProperty())->withSerialize($groups)->getSerialize());
    }

    #[DataProvider('provideSerializeAttributes')]
    public function testWithSerializeWrapsEachAttributeType(object $attribute): void
    {
        $this->assertSame([$attribute], (new ApiProperty())->withSerialize($attribute)->getSerialize());
    }

    /**
     * @return iterable<string, array{object}>
     */
    public static function provideSerializeAttributes(): iterable
    {
        yield 'Context' => [new Context(['enable_max_depth' => true])];
        yield 'Groups' => [new Groups(['read'])];
        yield 'Ignore' => [new Ignore()];
        yield 'MaxDepth' => [new MaxDepth(2)];
        yield 'SerializedName' => [new SerializedName('full_name')];
        yield 'SerializedPath' => [new SerializedPath('[profile][name]')];
    }

    public function testInvalidFetchModeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "fetchMode" option only accepts "batch", "lazy" given.');

        new ApiProperty(fetchMode: 'lazy');
    }

    public function testQueryParameters(): void
    {
        $queryParameters = ['camp' => '@=object', 'finished' => false, 'status' => ['open', 'in_progress']];

        $this->assertNull((new ApiProperty())->getQueryParameters());
        $this->assertSame($queryParameters, (new ApiProperty(queryParameters: $queryParameters))->getQueryParameters());
        $this->assertSame($queryParameters, (new ApiProperty())->withQueryParameters($queryParameters)->getQueryParameters());
    }

    #[DataProvider('provideInvalidQueryParameters')]
    public function testInvalidQueryParametersThrow(array $queryParameters, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new ApiProperty(queryParameters: $queryParameters);
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function provideInvalidQueryParameters(): iterable
    {
        yield 'list' => [['@=object'], 'The keys of the "queryParameters" option must be query parameter names, "0" given.'];
        yield 'null' => [['camp' => null], 'The value of the query parameter "camp" cannot be null.'];
    }

    public function testWithSerializeKeepsAList(): void
    {
        $serialize = [new Groups(['read']), new SerializedName('full_name')];

        $this->assertSame($serialize, (new ApiProperty())->withSerialize($serialize)->getSerialize());
    }
}
