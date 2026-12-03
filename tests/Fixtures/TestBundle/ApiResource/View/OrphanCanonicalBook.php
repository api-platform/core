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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\View;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Operation;

#[ApiResource(
    canonicalUriTemplate: '/orphan_canonical_books/{id}{._format}',
    operations: [
        new Get(uriTemplate: '/orphan_canonical_books/{id}/summary{._format}', output: OrphanCanonicalBookSummary::class, provider: [self::class, 'provideSummary']),
    ]
)]
final class OrphanCanonicalBook
{
    public int $id;
    public string $title;

    public static function provideSummary(Operation $operation, array $uriVariables = []): OrphanCanonicalBookSummary
    {
        $summary = new OrphanCanonicalBookSummary();
        $summary->id = (int) $uriVariables['id'];
        $summary->title = 'Dune';

        return $summary;
    }
}
