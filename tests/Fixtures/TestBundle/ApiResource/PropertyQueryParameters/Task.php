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

namespace ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\PropertyQueryParameters;

use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;

#[GetCollection(uriTemplate: '/query_parameters_tasks')]
#[Post(uriTemplate: '/query_parameters_tasks')]
#[Get(uriTemplate: '/query_parameters_tasks/{id}')]
#[Get(uriTemplate: '/query_parameters_projects/{projectId}/next_task', uriVariables: ['projectId' => new Link(fromClass: Project::class)])]
class Task
{
    public function __construct(public ?int $id = null)
    {
    }
}
