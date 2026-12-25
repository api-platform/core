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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonApi;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(
    shortName: 'JsonApiNamedDefinition',
    formats: ['jsonapi' => ['application/vnd.api+json'], 'json' => ['application/json']],
    operations: [
        new Get(uriTemplate: '/jsonapi_named_definitions/{id}', provider: [self::class, 'provide']),
        new Post(uriTemplate: '/jsonapi_named_definitions'),
    ],
    normalizationContext: ['groups' => ['named_definition:read'], 'openapi_definition_name' => 'Read'],
    denormalizationContext: ['groups' => ['named_definition:write'], 'openapi_definition_name' => 'Write'],
)]
class NamedDefinitionResource
{
    #[ApiProperty(identifier: true)]
    #[Groups(['named_definition:read'])]
    public int $id = 1;

    #[Groups(['named_definition:read', 'named_definition:write'])]
    public string $name = '';

    public string $internal = '';

    public static function provide(): self
    {
        return new self();
    }
}
