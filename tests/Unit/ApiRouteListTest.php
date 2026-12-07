<?php

declare(strict_types=1);

namespace Unit;

use ADT\ApiJsonRouter\ApiRouteList;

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
}
