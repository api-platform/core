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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\LinkSecurityOrder;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\McpTool;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\QueryParameter;
use Symfony\Component\Validator\Constraints\Positive;

#[ApiResource(
    shortName: 'LinkSecurityOrderThing',
    operations: [
        new Get(
            uriTemplate: '/link_security_order_projects/{projectId}/things/{id}',
            uriVariables: [
                'projectId' => new Link(fromClass: Project::class, security: 'projectId.accessible', securityMessage: 'No access to the project.'),
                'id' => new Link(fromClass: self::class),
            ],
            provider: [self::class, 'provide'],
            parameters: ['size' => new QueryParameter(constraints: [new Positive()])],
        ),
        new Get(
            uriTemplate: '/link_security_order_projects/{projectId}/things_using_object/{id}',
            uriVariables: [
                'projectId' => new Link(fromClass: Project::class, security: 'projectId.accessible and object.public'),
                'id' => new Link(fromClass: self::class),
            ],
            provider: [self::class, 'provide'],
        ),
    ],
    mcp: [
        'link_security_order_tool' => new McpTool(
            uriVariables: [
                'projectId' => new Link(fromClass: Project::class, security: 'projectId.accessible', securityMessage: 'No access to the project.'),
            ],
            provider: [self::class, 'provideForTool'],
            processor: [self::class, 'process'],
        ),
    ],
)]
final class Thing
{
    public function __construct(
        public ?string $id = null,
        public bool $public = false,
        public ?string $projectId = null,
    ) {
    }

    public static function provide(Operation $operation, array $uriVariables = []): ?self
    {
        return 'missing' === $uriVariables['id'] ? null : new self($uriVariables['id'], 'public' === $uriVariables['id']);
    }

    public static function provideForTool(): never
    {
        throw new \RuntimeException('The tool provider has been called.');
    }

    public static function process(mixed $data): mixed
    {
        return $data;
    }
}
