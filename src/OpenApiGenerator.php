<?php

declare(strict_types=1);

namespace ADT\ApiJsonRouter;

use InvalidArgumentException;
use stdClass;

/**
 * Builds an OpenAPI 3.1 document from the same route specification that ApiRouteList::addRoutesBySpecification() uses,
 * so the routes stay the single source of the API contract.
 *
 * OpenAPI 3.1 uses JSON Schema 2020-12, the dialect the router validates request bodies with,
 * so the `body` schema of a route is used as the request body schema unchanged.
 *
 * Route keys used besides the routing ones (all optional, the router ignores them):
 * - `api`: API ID; generate() with $api includes only the routes with this ID (one document per API)
 * - `title` (-> summary), `description`, `tags`, `deprecated`, `operationId`, `security`, `responses`
 * Like `body` and `parameters`, every key may be given once or as a map keyed by HTTP method (RouteSpecification);
 * several methods on one path have to be one route with a list of methods, because a route matching the path
 * answers 405 for another method instead of letting the next route match.
 * - `responses`: [status => ['description' => ..., 'schema' => JSON schema, 'headers' => [...]]]
 *   or [status => ['$ref' => '#/components/responses/...']]
 *
 * The result is a plain array; serialize it with json_encode() or a YAML dumper. Response status codes are
 * integer keys in PHP: a YAML dumper writes them unquoted, which OpenAPI tools read as numbers,
 * so quote them when dumping YAML.
 */
class OpenApiGenerator
{
	public const OPENAPI_VERSION = '3.1.0';

	private const PARAMETER_TYPES = [
		'int' => 'integer',
		'integer' => 'integer',
		'float' => 'number',
		'number' => 'number',
		'bool' => 'boolean',
		'boolean' => 'boolean',
		'string' => 'string',
	];

	/**
	 * @param array $document Document skeleton: `info` (required by OpenAPI), `servers`, `security`, `tags`,
	 *                        `components`, ...; `openapi` defaults to 3.1.0, `paths` is generated
	 */
	public function __construct(private array $document)
	{
	}

	/**
	 * @param array $routeSpecification The route specification as passed to ApiRouteList::addRoutesBySpecification()
	 * @param string|null $api Only routes whose `api` key equals this API ID; null = all routes
	 */
	public function generate(array $routeSpecification, ?string $api = null): array
	{
		$paths = [];
		foreach ($routeSpecification as $name => $route) {
			if ($api !== null && ($route['api'] ?? null) !== $api) {
				continue;
			}

			[$path, $pathParameterNames] = $this->convertPath((string) $route['path'], (string) $name);
			foreach ($this->getMethods($route) as $method) {
				$operationKey = strtolower($method);
				if (isset($paths[$path][$operationKey])) {
					throw new InvalidArgumentException("Route '$name': operation $method $path is defined twice.");
				}
				$paths[$path][$operationKey] = $this->createOperation($route, $method, $pathParameterNames);
			}
		}

		$document = ['openapi' => $this->document['openapi'] ?? self::OPENAPI_VERSION];
		foreach ($this->document as $key => $value) {
			if (!in_array($key, ['openapi', 'paths', 'components'], true)) {
				$document[$key] = $value;
			}
		}
		$document['paths'] = $paths ?: new stdClass();
		if (isset($this->document['components'])) {
			$document['components'] = $this->document['components'];
		}

		return $document;
	}

	/**
	 * Path mask `/api/items/<id>` -> `/api/items/{id}`, the same parameters as contributte/api-router
	 * recognizes (`<\w+>`); a parameter with a regex (`<id \d+>`) and optional segments (`[...]`)
	 * are rejected with InvalidArgumentException.
	 *
	 * @return array{string, string[]}
	 */
	private function convertPath(string $mask, string $routeName): array
	{
		if (str_contains($mask, '[') || str_contains($mask, ']')) {
			throw new InvalidArgumentException(
				"Route '$routeName': optional segments in path '$mask' cannot be described by OpenAPI."
			);
		}

		// contributte/api-router recognizes only <name>, a regex belongs to parameters.<name>.requirement
		if (preg_match('#<(?!\w+>)[^>]*>#', $mask)) {
			throw new InvalidArgumentException(
				"Route '$routeName': path '$mask' has a parameter with a regex,"
				. ' put it into parameters.<name>.requirement.'
			);
		}

		$names = [];
		$path = preg_replace_callback(
			'#<(\w+)>#',
			function (array $match) use (&$names): string {
				$names[] = $match[1];
				return '{' . $match[1] . '}';
			},
			$mask
		);

		return [$path, $names];
	}

	/**
	 * @return string[]
	 */
	private function getMethods(array $route): array
	{
		$methods = (array) $route['method'];
		return array_map(fn ($method): string => strtoupper((string) $method), array_values($methods));
	}

	private function valueForMethod(array $route, string $key, string $method): mixed
	{
		return RouteSpecification::valueForMethod($route, $key, $method);
	}

	/**
	 * @param string[] $pathParameterNames
	 */
	private function createOperation(array $route, string $method, array $pathParameterNames): array
	{
		$operation = [];

		$tags = $this->valueForMethod($route, 'tags', $method);
		if (!empty($tags)) {
			$operation['tags'] = array_values((array) $tags);
		}
		$fields = ['title' => 'summary', 'description' => 'description', 'operationId' => 'operationId'];
		foreach ($fields as $key => $field) {
			$value = $this->valueForMethod($route, $key, $method);
			if ($value !== null && $value !== '') {
				$operation[$field] = $value;
			}
		}

		$parameters = $this->createParameters(
			(array) ($this->valueForMethod($route, 'parameters', $method) ?? []),
			$pathParameterNames
		);
		if ($parameters) {
			$operation['parameters'] = $parameters;
		}

		$body = $this->valueForMethod($route, 'body', $method);
		if ($body !== null) {
			$operation['requestBody'] = [
				'required' => true,
				'content' => ['application/json' => ['schema' => $body]],
			];
		}

		$responses = (array) ($this->valueForMethod($route, 'responses', $method) ?? []);
		$operation['responses'] = $this->createResponses($responses);

		$security = $this->valueForMethod($route, 'security', $method);
		if ($security !== null) {
			$operation['security'] = $security;
		}
		if (!empty($this->valueForMethod($route, 'deprecated', $method))) {
			$operation['deprecated'] = true;
		}

		return $operation;
	}

	/**
	 * @param string[] $pathParameterNames
	 */
	private function createParameters(array $definitions, array $pathParameterNames): array
	{
		$parameters = [];

		// every path template parameter has to be declared, also those without a definition in the route
		foreach ($pathParameterNames as $name) {
			$parameters[] = $this->createParameter($name, (array) ($definitions[$name] ?? []), true);
		}
		foreach ($definitions as $name => $definition) {
			if (!in_array($name, $pathParameterNames, true)) {
				$parameters[] = $this->createParameter((string) $name, (array) $definition, false);
			}
		}

		return $parameters;
	}

	private function createParameter(string $name, array $definition, bool $inPath): array
	{
		$type = $definition['type'] ?? 'string';
		$schema = ['type' => self::PARAMETER_TYPES[$type] ?? $type];
		if (isset($definition['requirement'])) {
			$schema['pattern'] = '^(?:' . $definition['requirement'] . ')$';
		}
		if (array_key_exists('default', $definition) && !$inPath) {
			$schema['default'] = $definition['default'];
		}

		$parameter = ['name' => $name, 'in' => $inPath ? 'path' : 'query'];
		if (!empty($definition['description'])) {
			$parameter['description'] = $definition['description'];
		}
		$parameter['required'] = $inPath || !empty($definition['required']);
		$parameter['schema'] = $schema;

		return $parameter;
	}

	private function createResponses(array $definitions): array
	{
		if (!$definitions) {
			return [200 => ['description' => 'OK']];
		}

		$responses = [];
		foreach ($definitions as $status => $definition) {
			if (isset($definition['$ref'])) {
				$responses[$status] = ['$ref' => $definition['$ref']];
				continue;
			}

			$response = ['description' => $definition['description'] ?? ''];
			if (!empty($definition['headers'])) {
				$response['headers'] = $definition['headers'];
			}
			if (isset($definition['schema'])) {
				$response['content'] = ['application/json' => ['schema' => $definition['schema']]];
			}
			$responses[$status] = $response;
		}

		return $responses;
	}
}
