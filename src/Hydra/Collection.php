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

namespace ApiPlatform\Hydra;

use Symfony\Component\JsonStreamer\Attribute\StreamedName;

/**
 * @template T
 */
class Collection
{
    #[StreamedName('@context')]
    public ?string $context = null;

    #[StreamedName('@id')]
    public ?string $id = null;

    #[StreamedName('@type')]
    public string $type = 'Collection';

    public int $totalItems;

    public ?IriTemplate $search = null;
    public ?PartialCollectionView $view = null;

    /**
     * JsonStreamer reads the "@var" type: "list" makes it write a JSON array, "iterable" a JSON object.
     *
     * @var list<T>
     *
     * @phpstan-var iterable<T>
     */
    public iterable $member;
}
