<?php

declare(strict_types=1);

namespace Unit;

use ADT\ApiJsonRouter\ApiRouteList;
use ADT\ApiJsonRouter\Exception\ClientException;
use ADT\ApiJsonRouter\Exception\FormatInputException;

final class ApiRouteListTest extends BaseUnit
{
	public function testAddRoutesBySpecification(): void
	{
		$apiRouteList = new ApiRouteList('Api');
		$apiRouteList->addRoutesBySpecification([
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
					'required' => ['type'],
				],
				'title' => 'Create a request',
				'description' => 'Create a request for a specific device.',
			],
		]);

		$this->tester->assertIsArray(
			$apiRouteList->match(
				$this->getRequest(
					['type' => 'test'],
					'/api/devices/83ca7b69-7dbc-4a5e-96c0-03d3f46ec5eb/request',
					'POST'
				)
			)
		);
	}

	public function testQueryCannotSwitchToAnotherRoute(): void
	{
		$apiRouteList = new ApiRouteList('Api');
		$apiRouteList->addRoutesBySpecification([
			'/api/devices>GET' => [
				'path' => '/api/devices',
				'presenter' => 'Device',
				'method' => 'GET',
				'action' => 'list',
			],
		] + $this->getSpecification());

		$result = $apiRouteList->match(
			$this->getRequest(null, '/api/devices?presenter=DeviceRequest&action=create&_type=test&limit=10')
		);

		$this->tester->assertSame('Api:Device', $result['presenter']);
		$this->tester->assertSame('list', $result['action']);
		$this->tester->assertArrayNotHasKey('_type', $result);
		$this->tester->assertSame('10', $result['limit']);
	}

	private function createRoutesWithSharedPath(): ApiRouteList
	{
		return (new ApiRouteList('Api'))->addRoutesBySpecification([
			'items>PUT' => [
				'path' => '/api/items/<id>',
				'presenter' => 'Item',
				'method' => 'PUT',
				'action' => 'upsert',
				'body' => [
					'type' => 'object',
					'properties' => ['name' => ['type' => 'string']],
					'required' => ['name'],
				],
			],
			'items>DELETE' => [
				'path' => '/api/items/<id>',
				'presenter' => 'Item',
				'method' => 'DELETE',
				'action' => 'delete',
			],
		]);
	}

	public function testSeveralRoutesShareOnePathWithDifferentMethods(): void
	{
		$routes = $this->createRoutesWithSharedPath();

		$put = $routes->match($this->getRequest(['name' => 'A'], '/api/items/1', 'PUT'));
		$this->tester->assertSame('upsert', $put['action']);
		$this->tester->assertSame('A', $put['_name']);

		$delete = $routes->match($this->getRequest(null, '/api/items/1', 'DELETE'));
		$this->tester->assertSame('delete', $delete['action']);

		$this->tester->assertNull($routes->match($this->getRequest(null, '/api/other/1', 'DELETE')));
	}

	public function testMethodNotAllowedListsMethodsOfAllRoutesOfThePath(): void
	{
		$routes = $this->createRoutesWithSharedPath();

		$this->assertThrowsWithMessage(
			ClientException::class,
			'Allowed methods: PUT, DELETE. Used method: GET.',
			function () use ($routes) {
				$routes->match($this->getRequest(null, '/api/items/1', 'GET'));
			}
		);
	}

	public function testSameUrlWithDifferentPathMasks(): void
	{
		$routes = (new ApiRouteList('Api'))->addRoutesBySpecification([
			'items>GET' => [
				'path' => '/api/items/<id>',
				'presenter' => 'Item',
				'method' => 'GET',
				'action' => 'detail',
			],
			'items>DELETE' => [
				'path' => '/api/items/<itemId>',
				'presenter' => 'Item',
				'method' => 'DELETE',
				'action' => 'delete',
			],
		]);

		$delete = $routes->match($this->getRequest(null, '/api/items/1', 'DELETE'));
		$this->tester->assertSame('delete', $delete['action']);
		$this->tester->assertSame('1', $delete['itemId']);
	}

	public function testRoutesAreTriedInSpecificationOrder(): void
	{
		$routes = (new ApiRouteList('Api'))->addRoutesBySpecification([
			'a' => [
				'path' => '/x/<id>',
				'presenter' => 'X',
				'method' => 'GET',
				'action' => 'a',
				'parameters' => ['id' => ['type' => 'string', 'requirement' => '\d+']],
			],
			'b' => ['path' => '/x/<slug>', 'presenter' => 'X', 'method' => 'GET', 'action' => 'b'],
			'c' => [
				'path' => '/x/<id>',
				'presenter' => 'X',
				'method' => 'GET',
				'action' => 'c',
				'parameters' => ['id' => ['type' => 'string', 'requirement' => '\w+']],
			],
		]);

		$this->tester->assertSame('a', $routes->match($this->getRequest(null, '/x/5', 'GET'))['action']);
		$this->tester->assertSame('b', $routes->match($this->getRequest(null, '/x/abc', 'GET'))['action']);
	}

	public function testOtherErrorsOfALaterRouteAreNotHidden(): void
	{
		$routes = (new ApiRouteList('Api'))->addRoutesBySpecification([
			'items>DELETE' => [
				'path' => '/api/items/<id>',
				'presenter' => 'Item',
				'method' => 'DELETE',
				'action' => 'delete',
			],
			'items>PUT' => [
				'path' => '/api/items/<id>',
				'presenter' => 'Item',
				'method' => 'PUT',
				'action' => 'upsert',
				'body' => ['type' => 'object', 'required' => ['name']],
			],
		]);

		// DELETE answers 405 first, the invalid body of the PUT route must still be reported as such
		$this->assertThrows(FormatInputException::class, function () use ($routes) {
			$routes->match($this->getRequest(['other' => 1], '/api/items/1', 'PUT'));
		});
	}

	public function testMethodsDoNotLeakBetweenRoutes(): void
	{
		// the methods of a route used to accumulate into the next route given with a list of methods
		$routes = (new ApiRouteList('Api'))->addRoutesBySpecification([
			'a' => ['path' => '/a', 'presenter' => 'A', 'method' => 'POST', 'action' => 'create'],
			'b' => ['path' => '/b', 'presenter' => 'B', 'method' => ['GET', 'PUT'], 'action' => 'detail'],
		]);

		$this->assertThrowsWithMessage(
			ClientException::class,
			'Allowed methods: GET, PUT. Used method: POST.',
			function () use ($routes) {
				$routes->match($this->getRequest(null, '/b', 'POST'));
			}
		);
	}
}
