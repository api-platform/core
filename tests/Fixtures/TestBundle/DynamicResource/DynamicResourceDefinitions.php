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

namespace ApiPlatform\Tests\Fixtures\TestBundle\DynamicResource;

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\DynamicResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\NamedResourceFaqEntry;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Simulates resources defined at runtime (e.g. stored in a database): no PHP class per resource.
 */
final class DynamicResourceDefinitions
{
    public const FAQ = 'DynamicFaq';
    public const FAQ_LINK = 'DynamicFaqLink';
    public const ORM_FAQ = 'DynamicOrmFaq';

    /**
     * @return array<string, array{uriTemplate: string, properties: array<string, ApiProperty>, entityClass?: class-string}>
     */
    public static function all(): array
    {
        /** @var class-string $faq resource identified by a name which is not a class */
        $faq = self::FAQ; // @phpstan-ignore varTag.nativeType

        return [
            self::FAQ => [
                'uriTemplate' => '/dynamic/faq',
                'properties' => [
                    'id' => new ApiProperty(identifier: true, readable: true, writable: false, nativeType: Type::int()),
                    'question' => new ApiProperty(readable: true, writable: true, required: true, nativeType: Type::string()),
                    'answer' => new ApiProperty(readable: true, writable: true, nativeType: Type::string(), constraints: [new Length(max: 20)]),
                ],
            ],
            self::FAQ_LINK => [
                'uriTemplate' => '/dynamic/faq_links',
                'properties' => [
                    'id' => new ApiProperty(identifier: true, readable: true, writable: false, nativeType: Type::int()),
                    'faq' => new ApiProperty(readable: true, writable: false, readableLink: false, nativeType: Type::object($faq)),
                ],
            ],
            self::ORM_FAQ => [
                'uriTemplate' => '/dynamic/orm_faq',
                'entityClass' => NamedResourceFaqEntry::class,
                'properties' => [
                    'id' => new ApiProperty(identifier: true, readable: true, writable: false, nativeType: Type::int()),
                    'question' => new ApiProperty(readable: true, writable: true, required: true, nativeType: Type::string()),
                    'answer' => new ApiProperty(readable: true, writable: true, nativeType: Type::string()),
                ],
            ],
        ];
    }

    public static function has(string $resource): bool
    {
        return isset(self::all()[$resource]);
    }

    public static function resource(string $name): ApiResource
    {
        /** @var class-string $resource resource identified by a name which is not a class */
        $resource = $name;
        $definition = self::all()[$resource];
        $link = new Link(fromClass: $resource, identifiers: ['id'], parameterName: 'id');

        if (isset($definition['entityClass'])) {
            $stateOptions = new Options(entityClass: $definition['entityClass']);
            $operations = [
                new Get(class: $resource, shortName: $resource, name: $resource.'_get', uriTemplate: $definition['uriTemplate'].'/{id}', uriVariables: ['id' => $link], stateOptions: $stateOptions),
                new GetCollection(class: $resource, shortName: $resource, name: $resource.'_get_collection', uriTemplate: $definition['uriTemplate'], stateOptions: $stateOptions),
            ];
        } else {
            $operations = [
                new Get(class: $resource, shortName: $resource, name: $resource.'_get', uriTemplate: $definition['uriTemplate'].'/{id}', uriVariables: ['id' => $link], provider: [self::class, 'provide']),
                new GetCollection(class: $resource, shortName: $resource, name: $resource.'_get_collection', uriTemplate: $definition['uriTemplate'], provider: [self::class, 'provide']),
            ];
        }

        if (self::FAQ === $resource) {
            $operations[] = new Post(class: $resource, shortName: $resource, name: $resource.'_post', uriTemplate: $definition['uriTemplate'], processor: [self::class, 'process']);
            $operations[] = new Put(class: $resource, shortName: $resource, name: $resource.'_put', uriTemplate: $definition['uriTemplate'].'/{id}', uriVariables: ['id' => $link], provider: [self::class, 'provide'], processor: [self::class, 'process']);
            $operations[] = new Patch(class: $resource, shortName: $resource, name: $resource.'_patch', uriTemplate: $definition['uriTemplate'].'/{id}', uriVariables: ['id' => $link], provider: [self::class, 'provide'], processor: [self::class, 'process']);
        }

        return new ApiResource(
            class: $resource,
            shortName: $resource,
            operations: $operations,
        );
    }

    /**
     * @param array<string, mixed> $uriVariables
     */
    public static function process(mixed $data, Operation $operation, array $uriVariables = []): mixed
    {
        if ($data instanceof DynamicResource) {
            $data->__set('id', $operation instanceof Post ? 3 : (int) $uriVariables['id']);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $uriVariables
     *
     * @return DynamicResource|list<DynamicResource>|null
     */
    public static function provide(Operation $operation, array $uriVariables = []): DynamicResource|array|null
    {
        $resource = $operation->getClass();
        $items = [
            1 => new DynamicResource(self::FAQ, ['id' => 1, 'question' => 'What is API Platform?', 'answer' => 'A framework.']),
            2 => new DynamicResource(self::FAQ, ['id' => 2, 'question' => 'Is it free?', 'answer' => 'Yes.']),
        ];

        if (self::FAQ_LINK === $resource) {
            return new DynamicResource($resource, ['id' => 1, 'faq' => $items[1]]);
        }

        if ($operation instanceof GetCollection) {
            return array_values($items);
        }

        return $items[(int) $uriVariables['id']] ?? null;
    }
}
