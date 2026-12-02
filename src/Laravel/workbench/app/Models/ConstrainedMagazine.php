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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use Illuminate\Database\Eloquent\Model;

/**
 * The magazines, with parameters having their own validation rules.
 */
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/constrained_magazines',
            parameters: [
                'search' => new QueryParameter(constraints: ['required', 'min:3'], required: true),
                'issue' => new QueryParameter(schema: ['type' => 'integer', 'minimum' => 1], constraints: 'integer|min:1'),
            ],
        ),
        new Get(uriTemplate: '/constrained_magazines/{uuid}'),
    ],
)]
class ConstrainedMagazine extends Model
{
    protected $table = 'magazines';
    protected $primaryKey = 'uuid';
    protected $keyType = 'string';
    public $incrementing = false;
}
