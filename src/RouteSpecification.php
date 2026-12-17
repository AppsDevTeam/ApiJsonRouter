<?php

declare(strict_types=1);

namespace ADT\ApiJsonRouter;

/**
 * Helpers for one route of the route specification shared by ApiRouteList and OpenApiGenerator.
 *
 * A route serving several HTTP methods may give a value (`body`, `parameters`, `responses`, ...) either once
 * for all methods, or as a map keyed by HTTP method (['PUT' => ..., 'DELETE' => ...]).
 */
final class RouteSpecification
{
	public const HTTP_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS', 'TRACE'];

	/**
	 * The value of $key for $method: the value itself, or its entry for $method when it is a map keyed
	 * by HTTP method (null when the map has no entry for $method).
	 */
	public static function valueForMethod(array $route, string $key, string $method): mixed
	{
		if (!array_key_exists($key, $route)) {
			return null;
		}

		$value = $route[$key];
		if (is_array($value) && self::isMethodMap($value)) {
			return $value[strtoupper($method)] ?? null;
		}

		return $value;
	}

	public static function isMethodMap(array $value): bool
	{
		if ($value === []) {
			return false;
		}

		foreach (array_keys($value) as $key) {
			if (!is_string($key) || !in_array($key, self::HTTP_METHODS, true)) {
				return false;
			}
		}

		return true;
	}
}
