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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\LinkSecurityOrder\Project;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\LinkSecurityOrder\Thing;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class LinkSecurityOrderTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [Project::class, Thing::class];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function deniedUrlProvider(): iterable
    {
        yield 'existing item' => ['/link_security_order_projects/secret/things/1'];
        yield 'invalid parameter' => ['/link_security_order_projects/secret/things/1?size=-1'];
        yield 'item not found' => ['/link_security_order_projects/secret/things/missing'];
    }

    #[DataProvider('deniedUrlProvider')]
    public function testLinkSecurityIsCheckedFirst(string $url): void
    {
        self::createClient()->request('GET', $url);

        self::assertResponseStatusCodeSame(403);
        self::assertJsonContains(['detail' => 'No access to the project.']);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function grantedUrlProvider(): iterable
    {
        yield 'existing item' => ['/link_security_order_projects/accessible/things/1', 200];
        yield 'invalid parameter' => ['/link_security_order_projects/accessible/things/1?size=-1', 422];
        yield 'item not found' => ['/link_security_order_projects/accessible/things/missing', 404];
    }

    #[DataProvider('grantedUrlProvider')]
    public function testGrantedLinkSecurityDoesNotHideOtherErrors(string $url, int $expectedStatusCode): void
    {
        self::createClient()->request('GET', $url);

        self::assertResponseStatusCodeSame($expectedStatusCode);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function objectUrlProvider(): iterable
    {
        yield 'granted' => ['/link_security_order_projects/accessible/things_using_object/public', 200];
        yield 'denied by the object' => ['/link_security_order_projects/accessible/things_using_object/private', 403];
        yield 'item not found' => ['/link_security_order_projects/secret/things_using_object/missing', 404];
    }

    #[DataProvider('objectUrlProvider')]
    public function testLinkSecurityUsingObjectIsCheckedAfterRead(string $url, int $expectedStatusCode): void
    {
        self::createClient()->request('GET', $url);

        self::assertResponseStatusCodeSame($expectedStatusCode);
    }
}
