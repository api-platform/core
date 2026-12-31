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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\PreviousDataNested;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Patch;

#[Patch(
    uriTemplate: '/previous_data_nested/{id}',
    uriVariables: ['id'],
    provider: [self::class, 'provide'],
    processor: [self::class, 'process'],
)]
class PreviousDataNestedAccount
{
    public ?string $previousName = null;

    public ?string $previousMethod = null;

    public function __construct(
        public int $id = 1,
        public string $name = 'old',
        public PreviousDataNestedSettings $settings = new PreviousDataNestedSettings(),
    ) {
    }

    public static function provide(Operation $operation, array $uriVariables = [], array $context = []): self
    {
        return new self((int) $uriVariables['id']);
    }

    public static function process(self $data, Operation $operation, array $uriVariables = [], array $context = []): self
    {
        $data->previousName = $context['previous_data']->name;
        $data->previousMethod = $context['previous_data']->settings->method;

        return $data;
    }
}
