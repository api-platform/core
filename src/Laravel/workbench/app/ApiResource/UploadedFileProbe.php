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

namespace Workbench\App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;

#[ApiResource(
    operations: [
        new Post(
            uriTemplate: '/uploaded_file_probes',
            input: UploadedFileInput::class,
            processor: [self::class, 'process'],
        ),
    ]
)]
class UploadedFileProbe
{
    public ?string $path = null;

    public static function process(mixed $data): self
    {
        $probe = new self();
        $probe->path = $data->file?->getPathname();

        return $probe;
    }
}
