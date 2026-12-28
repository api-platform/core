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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\UpgradedNumericParameter;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class UpgradedNumericParameterTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [UpgradedNumericParameter::class];
    }

    public function testScalarOrListOfTheNativeTypeIsAccepted(): void
    {
        $client = self::createClient();

        $client->request('GET', 'upgraded_numeric_parameters?quantity=many');
        $this->assertResponseStatusCodeSame(422);

        $client->request('GET', 'upgraded_numeric_parameters?quantity=3');
        $this->assertResponseStatusCodeSame(200);

        $client->request('GET', 'upgraded_numeric_parameters?quantity[]=1&quantity[]=2');
        $this->assertResponseStatusCodeSame(200);

        $client->request('GET', 'upgraded_numeric_parameters?quantity[]=1&quantity[]=many');
        $this->assertResponseStatusCodeSame(422);
    }
}
