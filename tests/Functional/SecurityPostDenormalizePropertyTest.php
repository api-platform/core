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
use ApiPlatform\Test\Response;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SecuredRelationBook;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\SecuredRelationLibrary;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class SecurityPostDenormalizePropertyTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [SecuredRelationBook::class, SecuredRelationLibrary::class];
    }

    #[DataProvider('provideInvalidLibraries')]
    public function testInvalidRelationIsAViolation(array $payload): void
    {
        $response = $this->post($payload);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['library'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public static function provideInvalidLibraries(): iterable
    {
        yield 'missing' => [[]];
        yield 'null' => [['library' => null]];
        yield 'unknown IRI' => [['library' => '/secured_relation_libraries/3']];
        yield 'wrong type' => [['library' => 12]];
    }

    public function testDeniedRelationIsForbidden(): void
    {
        $this->post(['library' => '/secured_relation_libraries/'.SecuredRelationLibrary::CLOSED]);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testGrantedRelationIsAccepted(): void
    {
        $this->post(['library' => '/secured_relation_libraries/'.SecuredRelationLibrary::OPEN]);

        $this->assertResponseStatusCodeSame(201);
    }

    private function post(array $payload): Response
    {
        return self::createClient()->request('POST', '/secured_relation_books', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode((object) $payload, \JSON_THROW_ON_ERROR),
        ]);
    }
}
