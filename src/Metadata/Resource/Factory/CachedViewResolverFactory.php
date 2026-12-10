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

namespace ApiPlatform\Metadata\Resource\Factory;

use ApiPlatform\Metadata\Resource\ViewResolverInterface;
use ApiPlatform\Metadata\Util\CachedTrait;
use Psr\Cache\CacheItemPoolInterface;

/**
 * @internal
 */
final class CachedViewResolverFactory implements ViewResolverFactoryInterface
{
    use CachedTrait;

    public const CACHE_KEY = 'view_resolver';

    public function __construct(CacheItemPoolInterface $cacheItemPool, private readonly ViewResolverFactoryInterface $decorated)
    {
        $this->cacheItemPool = $cacheItemPool;
    }

    public function create(): ViewResolverInterface
    {
        return $this->getCached(self::CACHE_KEY, fn (): ViewResolverInterface => $this->decorated->create());
    }
}
