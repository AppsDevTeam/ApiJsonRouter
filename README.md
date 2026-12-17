# ApiJsonRouter

Creates a route that expects Json in request body, checks this body against Json schema supplied to the route and passes top level parameters to actions.

ApiJsonRouter extends [Contributte api-router](https://github.com/contributte/api-router) thus see the documentation for full routes definition.

[Opis JSON Schema](https://github.com/opis/json-schema) is used for full Json Schema standard validation.

Standard "draft-2020-12" is used for validation as default.

## Reserved query keys

The router drops these keys from the query string before matching, so they never reach action parameters:

- `presenter`, `action`, `method`, `post`, `files` – values set by the route itself; the query must not switch the request to another presenter or action and skip that route's JSON schema and parameter requirements.
- `do` – Nette signal; signals have no use on JSON API routes.
- any key starting with `_` – namespace of body parameters (`_type`, `_email` …), which are validated by the JSON schema only when they come from the body.

Other query parameters work as usual and path parameters (`<uuid>`) still take precedence over the query. The original value stays available via `$httpRequest->getQuery()`.

## Installation

```bash
composer require adt/api-json-router
```

## Example

### Router

```php
final class RouterFactory
{
    // Prepare your route specification
    public static function getApiRouteSpecification(): array 
    {
		return [
			'/api/devices>POST' => [
				'path' => '/api/devices/<uuid>/request',
				'presenter' => 'DeviceRequest',
				'method' => 'POST',
				'action' => 'create',
				'parameters' => [
					'uuid' => ['type' => 'string', 'requirement' => '.+'],
				],
				'body' => [
					'type' => 'object',
					'properties' => [
						'type' => ['type' => 'string'],
					],
					'required' => ['type']
				],
				'title' => 'Create a request',
				'description' => 'Create a request for a specific device.',
		    ]
	    ];
    }

    // Create API router
    public static function createRouter(): \ADT\ApiJsonRouter\ApiRouteList
    {
        $apiRouter = new \ADT\ApiJsonRouter\ApiRouteList('Api');
        $apiRouter->addRoutesBySpecification(self::getApiRouteSpecification());
        return $apiRouter;
    }
}
```

### DeviceRequest presenter

```php
class DeviceRequestPresenter extends Presenter 
{
    public function actionCreate(string $uuid, string $_type) 
    {
        // Check if you have access to a specific device
        if ($this->deviceQuery->create()->byUuid($uuid)) {
            $this->sendJsonError(404);
        }
    
        // Create a device request
        $deviceRequest = new DeviceRequest($device, $_type)
        $this->em->persist();
        $this->em->flush();
        
        // Send a response
        $this->sendJson(['uuid' => $deviceRequest->getUuid(), 'type' => $device->getType()]);
    }
}
```

### Docs presenter

```php
class DocsPresenter extends Presenter
{
	public function actionDefault()
	{
		// Generate API documentation in Markdown format
		$apiDocumentation = new ADT\ApiJsonRouter\ApiDocumentation('API Docs', RouterFactory::getApiRouteSpecification());
		$markdownApiDocumentation = $apiDocumentation->getDocumentation();

		// Generate API documentation in HTML format
		// e.g. you can use https://github.com/erusev/parsedown
		die((new \Parsedown())->text($markdownApiDocumentation));
	}
}
```

### Several methods on one path

One URL may be served by several routes with different HTTP methods, each with its own body schema. `ApiRouteList` tries the routes of the specification in their order (`ApiRouteGroup`); a route matching the URL but not the method does not stop the search, and `405 Method Not Allowed` (listing the methods of all routes matching the URL) is answered only when no route serves the method:

```php
'items>PUT' => [
	'path' => '/api/v0/items/<id>',
	'presenter' => 'Item',
	'method' => 'PUT',
	'action' => 'upsert',
	'parameters' => ['id' => ['type' => 'string', 'requirement' => '(\w|-)+']],
	'body' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]],
],
'items>DELETE' => [
	'path' => '/api/v0/items/<id>',
	'presenter' => 'Item',
	'method' => 'DELETE',
	'action' => 'delete',
	'parameters' => ['id' => ['type' => 'string', 'requirement' => '(\w|-)+']],
],
```

Alternatively one route with a list of methods; `action`, `parameters`, `body` and the OpenAPI keys below may then be given per HTTP method (`'action' => ['PUT' => 'upsert', 'DELETE' => 'delete']`, `'body' => ['PUT' => [...]]`). A method missing in a per-method `body` means no body validation for that method.

Do not use `[` and `]` in a `requirement`: contributte/api-router turns them into optional segments of the path mask. A regex belongs to `parameters.<name>.requirement`, not into the path (`<id \d+>` is not recognized).

### OpenAPI specification

`OpenApiGenerator` builds an OpenAPI 3.1 document from the same route specification, so the routes stay the single source of the API contract. OpenAPI 3.1 uses JSON Schema 2020-12, the dialect the router validates bodies with, so `body` becomes the request body schema unchanged.

Optional route keys used only by the generator (the router ignores them), each given once or per HTTP method:

| Key | OpenAPI |
|---|---|
| `api` | API ID; `generate($routes, 'my-api')` includes only routes with this ID (one document per API) |
| `title`, `description`, `tags`, `deprecated` | `summary`, `description`, `tags`, `deprecated` |
| `operationId` | `operationId` |
| `responses` | `[status => ['description' => ..., 'schema' => [...], 'headers' => [...]]]` or `[status => ['$ref' => '#/components/responses/...']]`; default `200 OK` |
| `security` | `security` of the operation |

`parameters` become path parameters (names in the path, always required) or query parameters; `requirement` becomes an anchored `pattern`. Optional path segments (`[...]`) cannot be described and are rejected.

```php
$generator = new \ADT\ApiJsonRouter\OpenApiGenerator([
	'info' => ['title' => 'Items', 'version' => '0.1.0'],
	'servers' => [['url' => 'https://example.com']],
	'components' => ['securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer']]],
]);
$document = $generator->generate(RouterFactory::getApiRouteSpecification(), 'items');

// JSON
file_put_contents('openapi/items.json', json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

// YAML (symfony/yaml): status codes are integer keys in PHP, quote them ('200':) as OpenAPI requires strings
$yaml = \Symfony\Component\Yaml\Yaml::dump($document, 20, 2, \Symfony\Component\Yaml\Yaml::DUMP_OBJECT_AS_MAP);
```

The document is a plain array; an empty JSON object (e.g. no `paths`) is a `stdClass`. Commit the generated file and regenerate it whenever the routes change.

### Error presenter

```php
class ErrorPresenter extends Presenter
{
	public function renderDefault(Exception $exception)
	{
		if ($exception instanceof ApiException) {
		    $this->sendJsonError($exception->getCode(), $exception->getMessage());
		}

		Debugger::log($exception, ILogger::EXCEPTION);

		$this->sendJsonError(500, 'There was an error processing your request. Please try again later.');
	}
}
```