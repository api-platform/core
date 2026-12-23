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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource;

use ApiPlatform\Metadata\Post;
use Symfony\Component\Validator\Constraints as Assert;

#[Post(
    uriTemplate: '/denormalization_validation_groups_generator_resources',
    validationContext: ['groups' => 'app.dummy_validation.group_generator'],
    processor: [self::class, 'process'],
)]
class DenormalizationValidationGroupsGeneratorResource
{
    #[Assert\NotBlank]
    public string $name = '';

    public static function process(self $data): self
    {
        return $data;
    }
}
