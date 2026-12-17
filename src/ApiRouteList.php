<?php

namespace ADT\ApiJsonRouter;

use Nette\Application\Routers\RouteList;

class ApiRouteList extends RouteList
{
	public function addRoutesBySpecification(array $apiRouteSpecification): self
	{
		// all routes of the specification in one ApiRouteGroup, in the order of the specification: a route matching
		// the URL but not the method answers 405, which must not stop the search, so several routes may serve one URL
		// with different methods (also when their path masks differ, e.g. <id> and <itemId>)
		$routes = [];
		foreach ($apiRouteSpecification as $route) {
			$routes[] = $this->createRoute($route);
		}

		if (count($routes) === 1) {
			$this->add($routes[0]);
		} elseif ($routes) {
			$this->add(new ApiRouteGroup($routes));
		}

		return $this;
	}

	private function createRoute(array $route): ApiRoute
	{
		if (is_array($route['method'])) {
			if (isset($route['action'])) {
				$methods = [];
				foreach ($route['method'] as $_method) {
					$methods[$_method] = $route['action'][$_method] ?? $route['action'];
				}
			} else {
				$methods = $route['method'];
			}
		} else {
			$methods = isset($route['action'])
				? [$route['method'] => $route['action']]
				: [$route['method']];
		}

		// `parameters` and `body` may be given per HTTP method (see RouteSpecification)
		return new ApiRoute($route['path'], $route['presenter'], [
			'methods' => $methods,
			'parameters' => RouteSpecification::valueForMethod($route, 'parameters', $this->getMethod()) ?? [],
		], RouteSpecification::valueForMethod($route, 'body', $this->getMethod()));
	}

	private function getMethod(): string
	{
		$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		if (
			$method === 'POST'
			&& preg_match('#^[A-Z]+$#D', $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? '')
		) {
			$method = $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'];
		}
		return $method;
	}
}
