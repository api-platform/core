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

namespace ApiPlatform\Documentation\Action;

use ApiPlatform\Documentation\ApiCatalogFactory;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\WebLink\JsonLinksetSerializer;

/**
 * Serves the API catalog document at the "api-catalog" well-known URI.
 *
 * Requires symfony/web-link 8.2 or later, which provides the link set serializer.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9727.html
 *
 * @author Florent Morselli <florent.morselli@spomky-labs.com>
 */
final class ApiCatalogAction
{
    public function __construct(
        private readonly ApiCatalogFactory $apiCatalogFactory,
        private readonly JsonLinksetSerializer $serializer = new JsonLinksetSerializer(),
    ) {
    }

    public function __invoke(): Response
    {
        $headers = [
            'Content-Type' => \sprintf('application/linkset+json; profile="%s"', ApiCatalogFactory::PROFILE),
            // RFC 9727, section 2: a HEAD request is answered with the link relation of section 3
            'Link' => \sprintf('<%s>; rel="api-catalog"', $this->apiCatalogFactory->getUrl()),
            'X-Content-Type-Options' => 'nosniff',
        ];

        return new Response($this->serializer->serialize($this->apiCatalogFactory->create(), \JSON_UNESCAPED_SLASHES), Response::HTTP_OK, $headers);
    }
}
