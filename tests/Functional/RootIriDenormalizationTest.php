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

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\Dummy;
use ApiPlatform\Tests\Fixtures\TestBundle\Entity\SecuredDummy;
use ApiPlatform\Tests\RecreateSchemaTrait;
use ApiPlatform\Tests\SetupClassResourcesTrait;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class RootIriDenormalizationTest extends ApiTestCase
{
    use RecreateSchemaTrait;
    use SetupClassResourcesTrait;

    protected static ?bool $alwaysBootKernel = false;

    public static function getResources(): array
    {
        return [Dummy::class, SecuredDummy::class];
    }

    protected function setUp(): void
    {
        if ($this->isMongoDB()) {
            $this->markTestSkipped();
        }

        $this->recreateSchema([Dummy::class, SecuredDummy::class]);
    }

    public function testPostWithRootIriStringIsRejected(): void
    {
        $client = self::createClient();
        $manager = static::getContainer()->get('doctrine')->getManager();
        $dummy = new Dummy();
        $dummy->setName('existing');
        $manager->persist($dummy);
        $manager->flush();
        $id = $dummy->getId();

        $client->request('POST', '/dummies', [
            'headers' => ['content-type' => 'application/ld+json'],
            'body' => json_encode('/dummies/'.$id),
        ]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertSame(1, (int) static::getContainer()->get('doctrine')->getManager()->getRepository(Dummy::class)->count([]));
    }

    public function testPostWithRootIriStringDoesNotLeakUnreadableItem(): void
    {
        $manager = static::getContainer()->get('doctrine')->getManager();
        $secured = new SecuredDummy();
        $secured->setTitle('private');
        $secured->setDescription('top secret description');
        $secured->setOwner('someone');
        $manager->persist($secured);
        $manager->flush();
        $id = $secured->getId();

        $client = self::createClient();
        $client->loginUser(new InMemoryUser('admin', 'kitten', ['ROLE_ADMIN']));
        $response = $client->request('POST', '/secured_dummies', [
            'headers' => ['content-type' => 'application/ld+json'],
            'body' => json_encode('/secured_dummies/'.$id),
        ]);

        $this->assertResponseStatusCodeSame(400);
        $this->assertStringNotContainsString('top secret description', $response->getContent(false));
    }
}
