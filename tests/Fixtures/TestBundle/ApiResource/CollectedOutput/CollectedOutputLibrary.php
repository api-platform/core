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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\CollectedOutput;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;

#[Get(uriTemplate: '/collected_output_libraries/{id}', output: CollectedBookListOutput::class, provider: [self::class, 'provide'])]
class CollectedOutputLibrary
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    public static function provide(): CollectedBookListOutput
    {
        $output = new CollectedBookListOutput();
        $output->books = [CollectedOutputBook::create(1, 'Dune'), CollectedOutputBook::create(2, 'Hyperion')];

        return $output;
    }
}
