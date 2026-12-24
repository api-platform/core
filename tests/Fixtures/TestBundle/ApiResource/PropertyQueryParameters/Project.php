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

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Operation;

#[Get(uriTemplate: '/query_parameters_projects/{id}', provider: [self::class, 'provide'])]
#[GetCollection(uriTemplate: '/query_parameters_projects', provider: [self::class, 'provideCollection'])]
class Project
{
    private static int $taskReads = 0;

    public function __construct(public int $id, private readonly ?\DateTimeImmutable $deadline = null)
    {
    }

    /**
     * @return array<int, Task>
     */
    #[ApiProperty(uriTemplate: '/query_parameters_tasks', queryParameters: ['project' => '@=object', 'finished' => false, 'status' => ['open', 'in_progress']])]
    public function getOpenTasks(): array
    {
        ++self::$taskReads;

        return [];
    }

    /**
     * @return array<int, Task>
     */
    #[ApiProperty(uriTemplate: '/query_parameters_tasks', queryParameters: ['due[before]' => '@=object.getDeadline()'])]
    public function getDueTasks(): array
    {
        ++self::$taskReads;

        return [];
    }

    /**
     * @return array<int, Task>
     */
    #[ApiProperty(readableLink: true, uriTemplate: '/query_parameters_tasks', queryParameters: ['project' => '@=object'])]
    public function getEmbeddedTasks(): array
    {
        return [new Task(3), new Task(4)];
    }

    #[ApiProperty(uriTemplate: '/query_parameters_projects/{projectId}/next_task', queryParameters: ['finished' => false])]
    public function getNextTask(): Task
    {
        ++self::$taskReads;

        return new Task(3);
    }

    #[ApiProperty(readable: false)]
    public function getDeadline(): ?\DateTimeImmutable
    {
        return $this->deadline;
    }

    public static function flushTaskReads(): int
    {
        $taskReads = self::$taskReads;
        self::$taskReads = 0;

        return $taskReads;
    }

    public static function provide(Operation $operation, array $uriVariables = []): self
    {
        return self::provideCollection()[$uriVariables['id'] - 1];
    }

    /**
     * @return list<self>
     */
    public static function provideCollection(): array
    {
        return [new self(1, new \DateTimeImmutable('2026-12-24T08:00:00+01:00')), new self(2)];
    }
}
