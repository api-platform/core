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

#[ApiResource(operations: [
    new Get(uriTemplate: '/contract_books/{id}{._format}', output: BookContract::class, provider: [self::class, 'provide']),
    new Get(uriTemplate: '/contract_books/{id}/report{._format}', output: ContractBookReport::class, provider: [self::class, 'provideReport']),
])]
final class ContractBook implements BookContract
{
    public int $id;

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        $book = new self();
        $book->id = (int) $uriVariables['id'];

        return $book;
    }

    public static function provideReport(Operation $operation, array $uriVariables = []): ContractBookReport
    {
        $report = new ContractBookReport();
        $report->pages = 412;

        return $report;
    }
}
