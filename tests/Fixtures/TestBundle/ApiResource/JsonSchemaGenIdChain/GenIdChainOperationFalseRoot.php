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
        uriTemplate: '/json_schema_gen_id_chain/operation_false_roots/{id}',
        normalizationContext: ['groups' => ['chain:read'], 'gen_id' => false],
        provider: [self::class, 'provide'],
    ),
])]
class GenIdChainOperationFalseRoot
{
    #[ApiProperty(identifier: true)]
    #[Groups(['chain:read'])]
    public ?int $id = null;

    #[Groups(['chain:read'])]
    public ?GenIdChainLeaf $leaf = null;

    public static function provide(): self
    {
        $leaf = new GenIdChainLeaf();
        $leaf->id = 3;
        $leaf->label = 'leaf';
        $root = new self();
        $root->id = 1;
        $root->leaf = $leaf;

        return $root;
    }
}
