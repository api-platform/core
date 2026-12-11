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

namespace ApiPlatform\Metadata;

/**
 * An object carrying the name of the resource it belongs to, used instead of its PHP class.
 *
 * @experimental
 */
interface ResourceAwareInterface
{
    public function getResource(): string;
}
