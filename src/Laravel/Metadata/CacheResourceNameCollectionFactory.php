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

namespace ApiPlatform\Laravel\Metadata;

use ApiPlatform\Laravel\Eloquent\Metadata\ModelMetadata;
use ApiPlatform\Metadata\Resource\Factory\CachedResourceNameCollectionFactory;
use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;

final class CacheResourceNameCollectionFactory implements ResourceNameCollectionFactoryInterface
{
    use MetadataCacheTrait;

    /**
     * @var array<string, ResourceNameCollection>
     */
    private array $localCache = [];

    public function __construct(
        private readonly ResourceNameCollectionFactoryInterface $decorated,
        private readonly string $cacheStore,
        private readonly ?ModelMetadata $modelMetadata = null,
    ) {
    }

    public function create(): ResourceNameCollection
    {
        return $this->cached(CachedResourceNameCollectionFactory::CACHE_KEY, fn (): ResourceNameCollection => $this->decorated->create());
    }
}
