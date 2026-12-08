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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\JsonSchemaGenIdChain;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use Symfony\Component\Serializer\Attribute\Groups;

#[ApiResource(operations: [
    new Get(
        uriTemplate: '/json_schema_gen_id_chain/null_roots/{id}',
        normalizationContext: ['groups' => ['chain:read']],
        provider: [self::class, 'provide'],
    ),
])]
class GenIdChainNullRoot
{
    #[ApiProperty(identifier: true)]
    #[Groups(['chain:read'])]
    public ?int $id = null;

    #[ApiProperty(genId: false)]
    #[Groups(['chain:read'])]
    public ?GenIdChainNullMiddle $first = null;

    public static function provide(): self
    {
        $leaf = new GenIdChainLeaf();
        $leaf->id = 3;
        $leaf->label = 'leaf';
        $middle = new GenIdChainNullMiddle();
        $middle->id = 2;
        $middle->second = $leaf;
        $root = new self();
        $root->id = 1;
        $root->first = $middle;

        return $root;
    }
}
