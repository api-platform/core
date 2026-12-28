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

namespace ApiPlatform\Laravel\Tests\Policy;

use Illuminate\Foundation\Auth\User;
use Workbench\App\Models\Ticket;

class TicketUpdateDenyPolicy
{
    public function view(?User $user, Ticket $ticket): bool
    {
        return true;
    }

    public function update(?User $user, Ticket $ticket): bool
    {
        return false;
    }

    public function delete(?User $user, Ticket $ticket): bool
    {
        return true;
    }
}
