<?php

namespace ADT\ApiJsonRouter;

use Nette;
use Nette\Application\Routers\RouteList;

class ApiRouteList extends RouteList
{
	public function addRoutesBySpecification(array $apiRouteSpecification): self
	{
		foreach ($apiRouteSpecification as $route) {
			if (is_array($route['method'])) {
				if (isset($route['action'])) {
					foreach ($route['method'] as $_method) {
						if (isset($route['action'][$_method])) {
							$methods[$_method] = $route['action'][$_method];
						}
						else {
							$methods[$_method] = $route['action'];
						}
					}

				} else {
					$methods = $route['method'];
				}

			} else {
				$methods = isset($route['action'])
					? [ $route['method'] => $route['action'] ]
					: [ $route['method'] ];
			}

			// `parameters` and `body` may be given per HTTP method (see RouteSpecification)
			$this->add(new ApiRoute($route['path'], $route['presenter'], [
				'methods' => $methods,
				'parameters' => RouteSpecification::valueForMethod($route, 'parameters', $this->getMethod()) ?? [],
			], RouteSpecification::valueForMethod($route, 'body', $this->getMethod())));
		}

		return $this;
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
