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

namespace ApiPlatform\Serializer\Tests;

use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\Serializer\QueryParametersResolver;
use ApiPlatform\Serializer\Tests\Fixtures\ApiResource\Dummy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QueryParametersResolverTest extends TestCase
{
    #[DataProvider('provideValues')]
    public function testResolve(mixed $value, string|array $expected): void
    {
        $this->assertSame(['foo' => $expected], $this->resolve(['foo' => $value], new QueryParametersResolverSource(new Dummy())));
    }

    /**
     * @return iterable<string, array{mixed, string|array<mixed>}>
     */
    public static function provideValues(): iterable
    {
        yield 'string' => ['object.relation', 'object.relation'];
        yield 'integer' => [3, '3'];
        yield 'zero' => [0, '0'];
        yield 'false' => [false, 'false'];
        yield 'true' => [true, 'true'];
        yield 'enum' => [QueryParametersResolverStatus::Open, 'open'];
        yield 'list' => [[QueryParametersResolverStatus::Open, 'closed'], ['open', 'closed']];
        yield 'map' => [['after' => '@=object.date'], ['after' => '2026-12-24T08:00:00+01:00']];
        yield 'expression in a list' => [['@=object.relation', '/dummies/2'], ['/dummies/1', '/dummies/2']];
        yield 'expression returning a resource' => ['@=object.relation', '/dummies/1'];
        yield 'expression calling a getter' => ['@=object.getPrivateRelation()', '/dummies/1'];
        yield 'expression returning a date' => ['@=object.date', '2026-12-24T08:00:00+01:00'];
        yield 'expression returning false' => ['@=object.relation == null', 'false'];
        yield 'expression returning an iterable of resources' => ['@=object.relations', ['/dummies/1']];
        yield 'expression returning a string starting with the expression prefix' => ['@=object.text', '@=object.relation'];
    }

    public function testResolveTheObjectItself(): void
    {
        $this->assertSame(['foo' => '/dummies/1'], $this->resolve(['foo' => '@=object'], new Dummy()));
    }

    #[DataProvider('provideMissingValues')]
    public function testResolveReturnsNullWhenAValueIsMissing(mixed $value): void
    {
        $this->assertNull($this->resolve(['bar' => 'constant', 'foo' => $value], new QueryParametersResolverSource(null)));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideMissingValues(): iterable
    {
        yield 'null' => ['@=object.relation'];
        yield 'null in a list' => [['@=object.relation']];
        yield 'empty iterable' => ['@=object.relations'];
    }

    public function testUnsupportedValueThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The value of the query parameter "foo" cannot be converted to a string, "stdClass" given.');

        $this->resolve(['foo' => new \stdClass()], new QueryParametersResolverSource(null));
    }

    private function resolve(array $queryParameters, object $object): ?array
    {
        $iriConverter = $this->createStub(IriConverterInterface::class);
        $iriConverter->method('getIriFromResource')->willReturn('/dummies/1');

        $resourceClassResolver = $this->createStub(ResourceClassResolverInterface::class);
        $resourceClassResolver->method('isResourceClass')->willReturnCallback(static fn (string $class): bool => Dummy::class === $class);

        return (new QueryParametersResolver($iriConverter, $resourceClassResolver))->resolve($queryParameters, $object);
    }
}

enum QueryParametersResolverStatus: string
{
    case Open = 'open';
}

final class QueryParametersResolverSource
{
    public \DateTimeImmutable $date;
    public string $text = '@=object.relation';

    /** @var \ArrayIterator<int, Dummy> */
    public \ArrayIterator $relations;

    private ?Dummy $privateRelation;

    public function __construct(public ?Dummy $relation)
    {
        $this->privateRelation = $relation;
        $this->date = new \DateTimeImmutable('2026-12-24T08:00:00+01:00');
        $this->relations = new \ArrayIterator($relation ? [$relation] : []);
    }

    public function getPrivateRelation(): ?Dummy
    {
        return $this->privateRelation;
    }
}
