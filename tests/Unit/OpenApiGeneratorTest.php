<?php

declare(strict_types=1);

namespace Unit;

use ADT\ApiJsonRouter\ApiRouteList;
use ADT\ApiJsonRouter\Exception\FormatInputException;
use ADT\ApiJsonRouter\OpenApiGenerator;
use InvalidArgumentException;
use stdClass;

final class OpenApiGeneratorTest extends BaseUnit
{
	private const ITEM_SCHEMA = [
		'type' => 'object',
		'properties' => [
			'name' => ['type' => 'string'],
			'note' => ['type' => ['string', 'null']],
		],
		'required' => ['name'],
	];

	public function testGenerateDocument(): void
	{
		$generator = new OpenApiGenerator([
			'info' => ['title' => 'Items', 'version' => '0.1.0'],
			'servers' => [['url' => 'https://example.com']],
			'components' => [
				'securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer']],
				'responses' => ['Unauthorized' => ['description' => 'Missing or wrong token']],
			],
		]);

		$document = $generator->generate($this->getItemSpecification(), 'items');

		$this->tester->assertSame([
			'openapi' => '3.1.0',
			'info' => ['title' => 'Items', 'version' => '0.1.0'],
			'servers' => [['url' => 'https://example.com']],
			'paths' => [
				'/api/v0/items/{id}' => [
					'put' => [
						'tags' => ['items'],
						'summary' => 'Create or update an item',
						'description' => 'Idempotent upsert.',
						'operationId' => 'upsertItem',
						'parameters' => [
							[
								'name' => 'id',
								'in' => 'path',
								'description' => 'Item ID',
								'required' => true,
								'schema' => ['type' => 'string', 'pattern' => '^(?:(\w|-)+)$'],
							],
						],
						'requestBody' => [
							'required' => true,
							'content' => ['application/json' => ['schema' => self::ITEM_SCHEMA]],
						],
						'responses' => [
							200 => [
								'description' => 'Stored',
								'content' => ['application/json' => ['schema' => ['type' => 'object']]],
							],
							401 => ['$ref' => '#/components/responses/Unauthorized'],
						],
						'security' => [['bearerAuth' => []]],
					],
					'delete' => [
						'tags' => ['items'],
						'summary' => 'Delete an item',
						'operationId' => 'deleteItem',
						'parameters' => [
							[
								'name' => 'id',
								'in' => 'path',
								'description' => 'Item ID',
								'required' => true,
								'schema' => ['type' => 'string', 'pattern' => '^(?:(\w|-)+)$'],
							],
						],
						'responses' => [
							200 => ['description' => 'Deleted'],
							401 => ['$ref' => '#/components/responses/Unauthorized'],
						],
						'security' => [['bearerAuth' => []]],
						'deprecated' => true,
					],
				],
			],
			'components' => [
				'securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer']],
				'responses' => ['Unauthorized' => ['description' => 'Missing or wrong token']],
			],
		], $document);
	}

	public function testPerMethodValuesOfOneRoute(): void
	{
		$generator = new OpenApiGenerator(['info' => ['title' => 'Items', 'version' => '1.0.0']]);

		$document = $generator->generate([
			'items' => [
				'path' => '/api/items',
				'presenter' => 'Item',
				'method' => ['GET', 'POST'],
				'action' => ['GET' => 'list', 'POST' => 'create'],
				'parameters' => ['GET' => ['page' => ['type' => 'int', 'default' => 1, 'description' => 'Page']]],
				'body' => ['POST' => self::ITEM_SCHEMA],
				'operationId' => ['GET' => 'listItems', 'POST' => 'createItem'],
				'responses' => ['POST' => [201 => ['description' => 'Created']]],
			],
		]);

		$this->tester->assertSame([
			'operationId' => 'listItems',
			'parameters' => [
				[
					'name' => 'page',
					'in' => 'query',
					'description' => 'Page',
					'required' => false,
					'schema' => ['type' => 'integer', 'default' => 1],
				],
			],
			'responses' => [200 => ['description' => 'OK']],
		], $document['paths']['/api/items']['get']);

		$this->tester->assertSame([
			'operationId' => 'createItem',
			'requestBody' => [
				'required' => true,
				'content' => ['application/json' => ['schema' => self::ITEM_SCHEMA]],
			],
			'responses' => [201 => ['description' => 'Created']],
		], $document['paths']['/api/items']['post']);
	}

	public function testPathParameterWithoutDefinition(): void
	{
		$generator = new OpenApiGenerator(['info' => ['title' => 'Items', 'version' => '1.0.0']]);

		$document = $generator->generate([
			'item' => ['path' => '/api/items/<id>/notes/<noteId>', 'presenter' => 'Item', 'method' => 'GET'],
		]);

		$operation = $document['paths']['/api/items/{id}/notes/{noteId}']['get'];
		$this->tester->assertSame(['id', 'noteId'], array_column($operation['parameters'], 'name'));
		$this->tester->assertSame(['path', 'path'], array_column($operation['parameters'], 'in'));
	}

	public function testRegexInMaskIsRejected(): void
	{
		// contributte/api-router does not recognize <id \d+>, the route would never match
		$generator = new OpenApiGenerator(['info' => ['title' => 'Items', 'version' => '1.0.0']]);

		$this->assertThrows(InvalidArgumentException::class, function () use ($generator) {
			$generator->generate([
				'item' => ['path' => '/api/items/<id \d+>', 'presenter' => 'Item', 'method' => 'GET'],
			]);
		});
	}

	public function testSeparateRoutesOfOnePathGiveOnePathItem(): void
	{
		$generator = new OpenApiGenerator(['info' => ['title' => 'Items', 'version' => '1.0.0']]);

		$document = $generator->generate([
			'items>PUT' => [
				'path' => '/api/items/<id>',
				'presenter' => 'Item',
				'method' => 'PUT',
				'body' => self::ITEM_SCHEMA,
			],
			'items>DELETE' => ['path' => '/api/items/<id>', 'presenter' => 'Item', 'method' => 'DELETE'],
		]);

		$this->tester->assertSame(['put', 'delete'], array_keys($document['paths']['/api/items/{id}']));
		$this->tester->assertArrayHasKey('requestBody', $document['paths']['/api/items/{id}']['put']);
		$this->tester->assertArrayNotHasKey('requestBody', $document['paths']['/api/items/{id}']['delete']);
	}

	public function testApiFilterAndEmptyPaths(): void
	{
		$generator = new OpenApiGenerator(['info' => ['title' => 'Other', 'version' => '1.0.0']]);

		$this->tester->assertCount(2, $generator->generate($this->getItemSpecification())['paths']);
		$this->tester->assertCount(1, $generator->generate($this->getItemSpecification(), 'items')['paths']);
		$other = $generator->generate($this->getItemSpecification(), 'other');
		$this->tester->assertInstanceOf(stdClass::class, $other['paths']);
		$this->tester->assertSame(
			'{"openapi":"3.1.0","info":{"title":"Other","version":"1.0.0"},"paths":{}}',
			json_encode($generator->generate($this->getItemSpecification(), 'other'))
		);
	}

	public function testOptionalSegmentIsRejected(): void
	{
		$generator = new OpenApiGenerator(['info' => ['title' => 'Items', 'version' => '1.0.0']]);

		$this->assertThrows(InvalidArgumentException::class, function () use ($generator) {
			$generator->generate([
				'items' => ['path' => '/api/items[/<id>]', 'presenter' => 'Item', 'method' => 'GET'],
			]);
		});
	}

	public function testDuplicateOperationIsRejected(): void
	{
		$generator = new OpenApiGenerator(['info' => ['title' => 'Items', 'version' => '1.0.0']]);

		$this->assertThrows(InvalidArgumentException::class, function () use ($generator) {
			$generator->generate([
				'a' => ['path' => '/api/items', 'presenter' => 'Item', 'method' => 'GET'],
				'b' => ['path' => '/api/items', 'presenter' => 'Item', 'method' => 'GET'],
			]);
		});
	}

	public function testRouterUsesPerMethodValuesAndIgnoresOpenApiKeys(): void
	{
		$originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
		try {
			// ApiRouteList resolves per-method values by the method of the current request
			$_SERVER['REQUEST_METHOD'] = 'PUT';
			$put = $this->createRouteList()->match($this->getRequest(['name' => 'A'], '/api/v0/items/abc-1', 'PUT'));
			$this->tester->assertSame('upsert', $put['action']);
			$this->tester->assertSame('A', $put['_name']);
			$this->assertThrows(FormatInputException::class, function () {
				$this->createRouteList()->match($this->getRequest(['note' => 'x'], '/api/v0/items/abc-1', 'PUT'));
			});

			$_SERVER['REQUEST_METHOD'] = 'DELETE';
			$delete = $this->createRouteList()->match($this->getRequest(null, '/api/v0/items/abc-1', 'DELETE'));
			$this->tester->assertSame('delete', $delete['action']);
			$this->tester->assertSame('abc-1', $delete['id']);
		} finally {
			if ($originalMethod === null) {
				unset($_SERVER['REQUEST_METHOD']);
			} else {
				$_SERVER['REQUEST_METHOD'] = $originalMethod;
			}
		}
	}

	private function createRouteList(): ApiRouteList
	{
		return (new ApiRouteList('Api'))->addRoutesBySpecification($this->getItemSpecification());
	}

	private function getItemSpecification(): array
	{
		return [
			'items>PUT,DELETE' => [
				'api' => 'items',
				'path' => '/api/v0/items/<id>',
				'presenter' => 'Item',
				'method' => ['PUT', 'DELETE'],
				'action' => ['PUT' => 'upsert', 'DELETE' => 'delete'],
				'parameters' => ['id' => ['type' => 'string', 'requirement' => '(\w|-)+', 'description' => 'Item ID']],
				'body' => ['PUT' => self::ITEM_SCHEMA],
				'title' => ['PUT' => 'Create or update an item', 'DELETE' => 'Delete an item'],
				'description' => ['PUT' => 'Idempotent upsert.'],
				'tags' => ['items'],
				'operationId' => ['PUT' => 'upsertItem', 'DELETE' => 'deleteItem'],
				'responses' => [
					'PUT' => [
						200 => ['description' => 'Stored', 'schema' => ['type' => 'object']],
						401 => ['$ref' => '#/components/responses/Unauthorized'],
					],
					'DELETE' => [
						200 => ['description' => 'Deleted'],
						401 => ['$ref' => '#/components/responses/Unauthorized'],
					],
				],
				'security' => [['bearerAuth' => []]],
				'deprecated' => ['DELETE' => true],
			],
			'legacy>GET' => [
				'path' => '/api/legacy',
				'presenter' => 'Legacy',
				'method' => 'GET',
			],
		];
	}
}
