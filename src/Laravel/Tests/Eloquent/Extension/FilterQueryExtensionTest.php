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

namespace ApiPlatform\Laravel\Tests\Eloquent\Extension;

use ApiPlatform\Laravel\Eloquent\Extension\FilterQueryExtension;
use ApiPlatform\Laravel\Eloquent\Filter\FilterInterface;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Parameter;
use ApiPlatform\Metadata\QueryParameter;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class FilterQueryExtensionTest extends TestCase
{
    public function testFilterContextIsAddedToTheContext(): void
    {
        $filter = new FilterQueryExtensionTestFilter();
        $operation = new GetCollection(parameters: [
            'name' => (new QueryParameter(key: 'name', filter: 'test_filter', filterContext: ['include_nulls' => true]))->setValue('foo'),
        ]);

        (new FilterQueryExtension($this->getFilterLocator($filter)))->apply($this->createStub(Builder::class), [], $operation);

        $this->assertTrue($filter->context['include_nulls']);
        $this->assertSame($operation, $filter->context['operation']);
    }

    public function testStringFilterContext(): void
    {
        $filter = new FilterQueryExtensionTestFilter();
        $operation = new GetCollection(parameters: [
            'name' => (new QueryParameter(key: 'name', filter: 'test_filter', filterContext: 'include_null_after'))->setValue('foo'),
        ]);

        (new FilterQueryExtension($this->getFilterLocator($filter)))->apply($this->createStub(Builder::class), [], $operation);

        $this->assertSame('foo', $filter->values);
        $this->assertSame($operation, $filter->context['operation']);
    }

    private function getFilterLocator(FilterInterface $filter): ContainerInterface
    {
        $filterLocator = $this->createStub(ContainerInterface::class);
        $filterLocator->method('has')->willReturn(true);
        $filterLocator->method('get')->willReturn($filter);

        return $filterLocator;
    }
}

final class FilterQueryExtensionTestFilter implements FilterInterface
{
    public mixed $values = null;

    /**
     * @var array<string, mixed>
     */
    public array $context = [];

    public function apply(Builder $builder, mixed $values, Parameter $parameter, array $context = []): Builder
    {
        $this->values = $values;
        $this->context = $context;

        return $builder;
    }
}
