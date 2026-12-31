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

namespace ApiPlatform\Tests\Functional;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\PropertyQueryParameters\Project;
use ApiPlatform\Tests\Fixtures\TestBundle\ApiResource\PropertyQueryParameters\Task;
use ApiPlatform\Tests\SetupClassResourcesTrait;

final class PropertyQueryParametersTest extends ApiTestCase
{
    use SetupClassResourcesTrait;

    private const OPEN_TASKS = '/query_parameters_tasks?project=/query_parameters_projects/%d&finished=false&status[]=open&status[]=in_progress';
    private const DUE_TASKS = '/query_parameters_tasks?due[before]=2026-12-24T08:00:00+01:00';
    private const EMBEDDED_TASKS = '/query_parameters_tasks?project=/query_parameters_projects/%d';
    private const NEXT_TASK = '/query_parameters_projects/%d/next_task?finished=false';

    protected static ?bool $alwaysBootKernel = false;

    /**
     * @return class-string[]
     */
    public static function getResources(): array
    {
        return [Project::class, Task::class];
    }

    protected function setUp(): void
    {
        Project::flushTaskReads();
    }

    public function testHal(): void
    {
        $projects = $this->requestDecoded('/query_parameters_projects', 'application/hal+json')['_embedded']['item'];

        $this->assertSame([
            'self' => ['href' => '/query_parameters_projects/1'],
            'openTasks' => ['href' => \sprintf(self::OPEN_TASKS, 1)],
            'dueTasks' => ['href' => self::DUE_TASKS],
            'embeddedTasks' => ['href' => \sprintf(self::EMBEDDED_TASKS, 1)],
            'nextTask' => ['href' => \sprintf(self::NEXT_TASK, 1)],
        ], $projects[0]['_links']);
        $this->assertSame([
            'self' => ['href' => '/query_parameters_projects/2'],
            'openTasks' => ['href' => \sprintf(self::OPEN_TASKS, 2)],
            'embeddedTasks' => ['href' => \sprintf(self::EMBEDDED_TASKS, 2)],
            'nextTask' => ['href' => \sprintf(self::NEXT_TASK, 2)],
        ], $projects[1]['_links']);
        $this->assertSame(0, Project::flushTaskReads());
    }

    public function testHalLinksAndEmbedsAReadableLink(): void
    {
        $project = $this->requestDecoded('/query_parameters_projects/1', 'application/hal+json');

        $this->assertSame(['href' => \sprintf(self::EMBEDDED_TASKS, 1)], $project['_links']['embeddedTasks']);
        $this->assertSame([
            'embeddedTasks' => [
                ['_links' => ['self' => ['href' => '/query_parameters_tasks/3']], 'id' => 3],
                ['_links' => ['self' => ['href' => '/query_parameters_tasks/4']], 'id' => 4],
            ],
        ], $project['_embedded']);
    }

    public function testJsonLd(): void
    {
        $projects = $this->requestDecoded('/query_parameters_projects', 'application/ld+json')['hydra:member'];

        $this->assertSame(\sprintf(self::OPEN_TASKS, 1), $projects[0]['openTasks']);
        $this->assertSame(self::DUE_TASKS, $projects[0]['dueTasks']);
        $this->assertSame(\sprintf(self::EMBEDDED_TASKS, 1), $projects[0]['embeddedTasks']);
        $this->assertSame(\sprintf(self::NEXT_TASK, 1), $projects[0]['nextTask']);
        $this->assertSame(\sprintf(self::OPEN_TASKS, 2), $projects[1]['openTasks']);
        $this->assertNull($projects[1]['dueTasks'] ?? null);
        $this->assertSame(0, Project::flushTaskReads());
    }

    public function testJsonApi(): void
    {
        $this->assertSame([
            'openTasks' => \sprintf(self::OPEN_TASKS, 1),
            'dueTasks' => self::DUE_TASKS,
            'embeddedTasks' => \sprintf(self::EMBEDDED_TASKS, 1),
            'nextTask' => \sprintf(self::NEXT_TASK, 1),
        ], $this->requestDecoded('/query_parameters_projects/1', 'application/vnd.api+json')['links']);
        $this->assertSame([
            'openTasks' => \sprintf(self::OPEN_TASKS, 2),
            'embeddedTasks' => \sprintf(self::EMBEDDED_TASKS, 2),
            'nextTask' => \sprintf(self::NEXT_TASK, 2),
        ], $this->requestDecoded('/query_parameters_projects/2', 'application/vnd.api+json')['links']);
    }

    private function requestDecoded(string $uri, string $format): array
    {
        $body = $this->request($uri, $format);
        array_walk_recursive($body, static function (mixed &$value): void {
            $value = \is_string($value) ? rawurldecode($value) : $value;
        });

        return $body;
    }

    private function request(string $uri, string $format): array
    {
        $response = self::createClient()->request('GET', $uri, ['headers' => ['Accept' => $format]]);
        $this->assertResponseIsSuccessful();

        return $response->toArray();
    }
}
