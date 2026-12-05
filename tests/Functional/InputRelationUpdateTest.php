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
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\InputRelationUpdate\InputRelationAuthor;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\InputRelationUpdate\InputRelationBook;
use ApiPlatform\Tests\SetupClassResourcesTrait;

class InputRelationUpdateTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [InputRelationBook::class, InputRelationAuthor::class];
    }

    public function testRelationWithAnIdInsideAnInputUpdatesTheExistingResource(): void
    {
        self::createClient()->request('POST', '/input_relation_books', [
            'headers' => ['Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'json' => ['author' => ['id' => '/input_relation_authors/1', 'name' => 'Renamed']],
        ]);

        $this->assertResponseStatusCodeSame(201);
        $this->assertJsonContains(['authorName' => 'Renamed', 'authorProvided' => true]);
    }
}
