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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\DottedKeyInput;

use Symfony\Component\Serializer\Attribute\Ignore;

class DottedKeyCustomer
{
    public string $name = '';

    #[Ignore]
    public bool $admin = false;
}
