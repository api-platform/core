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

namespace Workbench\App\Models;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use Illuminate\Database\Eloquent\Model;

#[ApiResource]
#[ApiResource(
    uriTemplate: '/pupils/{pupilId}/teacher',
    uriVariables: [
        'pupilId' => new Link(fromClass: Pupil::class, fromProperty: 'teacher', identifiers: ['id']),
    ],
    operations: [new Get()]
)]
class Teacher extends Model
{
    protected $fillable = ['name'];
}
