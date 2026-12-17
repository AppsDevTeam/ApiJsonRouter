<?php

declare(strict_types=1);

namespace ADT\ApiJsonRouter;

use ADT\ApiJsonRouter\Exception\ClientException;
use Nette;

/**
 * The routes of one route specification, tried in order. A route whose path matches but whose method does not answers
 * 405 (ApiRoute::resolveMethod()), which must not stop the search, so several routes may serve one URL with different
 * HTTP methods (e.g. PUT and DELETE of one resource, each with its own body schema). 405 is thrown only when no route
 * matches, listing the methods of all routes whose path matched. Created by ApiRouteList::addRoutesBySpecification().
 */
final class ApiRouteGroup implements Nette\Routing\Router
{
	/**
	 * @param ApiRoute[] $routes
	 */
	public function __construct(private array $routes)
	{
	}

	/**
	 * @throws ClientException
	 */
	public function match(Nette\Http\IRequest $httpRequest): ?array
	{
		$allowedMethods = [];
		foreach ($this->routes as $route) {
			try {
				$params = $route->match($httpRequest);
			} catch (ClientException $e) {
				if ($e->getCode() !== Nette\Http\IResponse::S405_MethodNotAllowed) {
					throw $e;
				}
				array_push($allowedMethods, ...$route->getMethods());
				continue;
			}

			if ($params !== null) {
				return $params;
			}
		}

		if ($allowedMethods) {
			throw new ClientException(
				'Allowed methods: ' . implode(', ', array_unique($allowedMethods))
				. '. Used method: ' . $httpRequest->getMethod() . '.',
				Nette\Http\IResponse::S405_MethodNotAllowed
			);
		}

		return null;
	}

	public function constructUrl(array $params, Nette\Http\UrlScript $refUrl): ?string
	{
		foreach ($this->routes as $route) {
			$url = $route->constructUrl($params, $refUrl);
			if ($url !== null) {
				return $url;
			}
		}

		return null;
	}
}
