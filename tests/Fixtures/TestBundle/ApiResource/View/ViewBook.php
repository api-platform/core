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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Patch;

#[ApiResource(
    canonicalUriTemplate: '/view_books/{id}{._format}',
    operations: [
        new Get(uriTemplate: '/view_books/{id}{._format}', provider: [self::class, 'provide']),
        new Get(uriTemplate: '/view_books/{id}/summary{._format}', canonicalUriTemplate: '/view_books/{id}{._format}', output: ViewBookSummary::class, provider: [self::class, 'provideSummary']),
        new Get(uriTemplate: '/view_books/{id}/report{._format}', output: ViewBookReport::class, provider: [self::class, 'provideReport']),
        new Patch(uriTemplate: '/view_books/{id}{._format}', canonicalUriTemplate: '/view_books/{id}{._format}', output: ViewBookSummary::class, provider: [self::class, 'provide'], processor: [self::class, 'processSummary']),
        new GetCollection(uriTemplate: '/view_books{._format}', itemUriTemplate: '/view_books/{id}{._format}', output: ViewBookListItem::class, provider: [self::class, 'provideListItems']),
    ]
)]
final class ViewBook
{
    public int $id;
    public string $title;
    public string $isbn;

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        $book = new self();
        $book->id = (int) $uriVariables['id'];
        $book->title = 'Dune';
        $book->isbn = '9780441013593';

        return $book;
    }

    public static function provideSummary(Operation $operation, array $uriVariables = []): ViewBookSummary
    {
        $summary = new ViewBookSummary();
        $summary->id = (int) $uriVariables['id'];
        $summary->title = 'Dune';
        $summary->excerpt = 'A beginning is the time for taking the most delicate care.';

        return $summary;
    }

    public static function provideReport(Operation $operation, array $uriVariables = []): ViewBookReport
    {
        $report = new ViewBookReport();
        $report->pages = 412;

        return $report;
    }

    public static function processSummary(self $data, Operation $operation, array $uriVariables = [], array $context = []): ViewBookSummary
    {
        $summary = new ViewBookSummary();
        $summary->id = $data->id;
        $summary->title = $data->title;
        $summary->excerpt = 'A beginning is the time for taking the most delicate care.';

        return $summary;
    }

    /**
     * @return list<ViewBookListItem>
     */
    public static function provideListItems(Operation $operation, array $uriVariables = []): array
    {
        $item = new ViewBookListItem();
        $item->id = 1;
        $item->label = 'Dune';

        return [$item];
    }
}
