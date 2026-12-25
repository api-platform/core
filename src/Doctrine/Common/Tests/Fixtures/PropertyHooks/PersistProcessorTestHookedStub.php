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

namespace ApiPlatform\Doctrine\Common\Tests\Fixtures\PropertyHooks;

/**
 * Property hooks need PHP 8.4: this file is only loaded by tests that require it.
 *
 * @internal
 */
class PersistProcessorTestHookedStub
{
    public ?string $id = null;

    /**
     * Stored on the related object; declared before it, so a property-by-property copy in
     * declaration order reaches it while the related object is still the previous one.
     */
    public ?string $status {
        get => $this->target?->status;
        set(?string $value) {
            if (null !== $this->target) {
                $this->target->status = $value;
            }
        }
    }

    public ?PersistProcessorTestHookTargetStub $target = null;
}
