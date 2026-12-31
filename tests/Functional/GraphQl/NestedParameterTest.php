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

namespace ApiPlatform\Tests\Functional\GraphQl;

use ApiPlatform\GraphQl\Test\GraphQlTestTrait;
use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\GraphQlNestedParameter;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class NestedParameterTest extends ApiTestCase
{
    use GraphQlTestTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [GraphQlNestedParameter::class];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('provideArguments')]
    public function testArgumentIsGivenToTheParameterWithADottedKey(string $arguments, array $expected): void
    {
        $json = $this->executeGraphQl(\sprintf('{ graphQlNestedParameters(%s) { name } }', $arguments))->toArray(false);

        $this->assertArrayNotHasKey('errors', $json, json_encode($json['errors'] ?? null));
        $this->assertSame($expected, array_column($json['data']['graphQlNestedParameters'], 'name'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function provideArguments(): iterable
    {
        yield 'key' => ['parent__name: "foo"', ['parent.name=foo']];
        yield 'property' => ['search: {name: "foo", parent__name: "bar"}', ['search[name]=foo', 'search[parent.name]=bar']];
    }
}
