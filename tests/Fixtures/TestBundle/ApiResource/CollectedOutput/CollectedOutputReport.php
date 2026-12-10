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

#[Get(uriTemplate: '/collected_output_reports/{id}', output: CollectedReadOnlyIdOutput::class, provider: [self::class, 'provide'])]
class CollectedOutputReport
{
    #[ApiProperty(identifier: true)]
    public ?int $id = null;

    public static function provide(): CollectedReadOnlyIdOutput
    {
        return new CollectedReadOnlyIdOutput(1, 'Yearly');
    }
}
