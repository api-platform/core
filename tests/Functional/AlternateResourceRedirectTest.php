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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\RedirectTarget;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class AlternateResourceRedirectTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [RedirectTarget::class];
    }

    public static function redirectStatuses(): iterable
    {
        yield [301];
        yield [302];
        yield [307];
        yield [308];
    }

    #[DataProvider('redirectStatuses')]
    public function testRedirectsToTheCanonicalIri(int $status): void
    {
        self::createClient()->request('GET', "/redirect_targets_$status/1", ['headers' => ['Accept' => 'application/ld+json']]);

        $this->assertResponseStatusCodeSame($status);
        $this->assertResponseHeaderSame('Location', '/redirect_targets/1');
        $this->assertJsonContains(['@id' => '/redirect_targets/1']);
    }
}
