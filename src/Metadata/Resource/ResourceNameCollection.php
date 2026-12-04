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

namespace ApiPlatform\Metadata\Resource;

/**
 * A collection of resource class names.
 *
 * @author Kévin Dunglas <dunglas@gmail.com>
 */
final class ResourceNameCollection implements \IteratorAggregate, \Countable
{
    /**
     * @param string[]                    $classes
     * @param array<class-string, string> $collected input and output classes mapped to their short name
     */
    public function __construct(private readonly array $classes = [], private readonly array $collected = [])
    {
    }

    public function getCollectedShortName(string $class): ?string
    {
        return $this->collected[$class] ?? null;
    }

    public function isCollected(string $class): bool
    {
        return isset($this->collected[$class]);
    }

    /**
     * {@inheritdoc}
     *
     * @return \Traversable<string>
     */
    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->classes);
    }

    /**
     * {@inheritdoc}
     */
    public function count(): int
    {
        return \count($this->classes);
    }
}
