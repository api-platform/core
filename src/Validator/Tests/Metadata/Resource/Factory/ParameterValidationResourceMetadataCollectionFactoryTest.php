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

namespace ApiPlatform\Validator\Tests\Metadata\Resource\Factory;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceMetadataCollection;
use ApiPlatform\Validator\Metadata\Resource\Factory\ParameterValidationResourceMetadataCollectionFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class ParameterValidationResourceMetadataCollectionFactoryTest extends TestCase
{
    public function testKeepsDeclaredConstraints(): void
    {
        $decorated = $this->createStub(ResourceMetadataCollectionFactoryInterface::class);
        $decorated->method('create')->willReturn(new ResourceMetadataCollection(\stdClass::class, [
            new ApiResource(
                operations: [
                    'get_collection' => new GetCollection(parameters: [
                        'declared' => new QueryParameter(key: 'declared', schema: ['minLength' => 2], constraints: [new NotBlank()]),
                        'fromSchema' => new QueryParameter(key: 'fromSchema', schema: ['minLength' => 2]),
                    ]),
                ],
            ),
        ]));

        $parameters = (new ParameterValidationResourceMetadataCollectionFactory($decorated))->create(\stdClass::class)->getOperation('get_collection')->getParameters();

        $this->assertNotNull($parameters);
        $this->assertEquals([new NotBlank()], $parameters->get('declared')?->getConstraints());
        $this->assertEquals(new Length(min: 2), $parameters->get('fromSchema')?->getConstraints());
    }
}
