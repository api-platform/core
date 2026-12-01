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

namespace ApiPlatform\Laravel\Tests\Eloquent\Filter;

use ApiPlatform\Laravel\Eloquent\Filter\BooleanFilter;
use ApiPlatform\Metadata\QueryParameter;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\TestCase;

final class BooleanFilterTest extends TestCase
{
    public function testOperator(): void
    {
        $f = new BooleanFilter();
        $builder = $this->createStub(Builder::class);
        $this->assertEquals($builder, $f->apply($builder, ['is_active' => 'true'], new QueryParameter(key: 'isActive', property: 'is_active')));
    }

    public function testStringBoolean(): void
    {
        $builder = $this->createMock(Builder::class);
        $builder->expects($this->once())->method('where')->with('is_active', false)->willReturnSelf();

        (new BooleanFilter())->apply($builder, '0', new QueryParameter(key: 'isActive', property: 'is_active'));
    }

    public function testNativeBoolean(): void
    {
        $builder = $this->createMock(Builder::class);
        $builder->expects($this->once())->method('where')->with('is_active', true)->willReturnSelf();

        (new BooleanFilter())->apply($builder, true, new QueryParameter(key: 'isActive', property: 'is_active'));
    }

    public function testNativeFalse(): void
    {
        $builder = $this->createMock(Builder::class);
        $builder->expects($this->once())->method('where')->with('is_active', false)->willReturnSelf();

        (new BooleanFilter())->apply($builder, false, new QueryParameter(key: 'isActive', property: 'is_active'));
    }

    public function testInvalidStringIsIgnored(): void
    {
        $builder = $this->createMock(Builder::class);
        $builder->expects($this->never())->method('where');

        $this->assertSame($builder, (new BooleanFilter())->apply($builder, 'yes', new QueryParameter(key: 'isActive', property: 'is_active')));
    }
}
