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
 * @internal
 *
 * @phpstan-require-extends Operation
 */
trait CascadeFromResource
{
    use WithResourceTrait;

    public function cascadeFromResource(ApiResource $apiResource, array $ignoredOptions = []): static
    {
        $output = $this->getOutput() ?? $apiResource->getOutput();
        $outputClass = \is_array($output) ? $output['class'] ?? null : (\is_string($output) ? $output : null);
        // The canonical template of the resource would turn an output of another class into a view of the resource
        if (null !== $outputClass && $outputClass !== ($this->getClass() ?? $apiResource->getClass())) {
            $ignoredOptions[] = 'canonicalUriTemplate';
        }

        return $this->copyFrom($apiResource, $ignoredOptions);
    }
}
