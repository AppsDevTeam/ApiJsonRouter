<?php

namespace Unit;

use ADT\ApiJsonRouter\ApiRoute;
use ADT\ApiJsonRouter\Exception\FormatInputException;
use ADT\ApiJsonRouter\Exception\FormatSchemaException;
use Nette\Http\Request;
use Nette\Http\UrlScript;

class ApiRouteTest extends BaseUnit
{
	public function testEmptySchema()
	{
		$route = $this->getRoute(null);

		$request = $this->getRequest([
			'login' => 'freediver',
		]);

		$appRequest = $route->match($request);

		$this->assertJsonParametersCount(0, $appRequest);
	}

	public function testInvalidBody()
	{
		$route = $this->getRoute([
			'type' => 'object',
			'properties' => [
				'login' => [
					'type' => 'string',
				],
			],
		]);

		$url = new UrlScript('http://www.example.com/api/item', '/');
		$bodyJson = 'wrong json body';
		$request = new Request($url, method: 'GET', rawBodyCallback: function () use ($bodyJson) {
			return $bodyJson;
		});

		$this->assertThrowsWithMessage(
			FormatInputException::class,
			'Input data is not valid JSON.',
			function () use ($route, $request) {
				$route->match($request);
			}
		);
	}

	public function testBodyAgainstSchemaError()
	{
		$route = $this->getRoute([
			'type' => 'object',
			'properties' => [
				'login' => [
					'type' => 'string',
					'minLength' => 50,
				],
			],
		]);

		$request = $this->getRequest([
			'login' => 'freediver',
		]);

		$this->assertThrowsWithMessage(
			FormatInputException::class,
			'{"/login":["Minimum string length is 50, found 9"]}',
			function () use ($route, $request) {
				$route->match($request);
			}
		);
	}

	public function testInvalidSchemeError()
	{
		$route = $this->getRoute([
			'type' => 'object',
			'properties' => [
				'login' => [
					'type' => 'string',
					'minLength' => 'xxx',
				],
			],
		]);

		$request = $this->getRequest([
			'login' => 'freediver',
		]);

		$this->assertThrowsWithMessage(
			FormatSchemaException::class,
			'{"/properties/login":["minLength must be a non-negative integer"]}',
			function () use ($route, $request) {
				$route->match($request);
			}
		);
	}

	public function testUnresolvedError()
	{
		$route = $this->getRoute([
			'$ref' => 'http://example.com/{folder}/{file}.json',
			'$vars' => [
				'folder' => 'user',
				'file' => 'schema'
			]
		]);

		$request = $this->getRequest([
			'login' => 'freediver',
		]);

		$this->assertThrowsWithMessage(
			FormatSchemaException::class,
			'{"/":["Unresolved reference: http://example.com/user/schema.json"]}',
			function () use ($route, $request) {
				$route->match($request);
			}
		);
	}


	public function testOtherError()
	{
		$route = $this->getRoute([
			'$id' => 'https://example.com/schemas/address',
			'type' => 'object',
			'properties' => [
				'login' => [
					'$id' => 'https://example.com/schemas/address',
					'type' => 'string',
				],
			],
		]);

		$request = $this->getRequest([
			'login' => 'freediver',
		]);

		$this->assertThrowsWithMessage(
			FormatSchemaException::class,
			'{"/":"Duplicate schema id: https://example.com/schemas/address#"}',
			function () use ($route, $request) {
				$route->match($request);
			}
		);
	}

	public function testSuccess()
	{
		$route = $this->getRoute([
			'type' => 'object',
			'properties' => [
				'login' => [
					'type' => 'string',
					'maxLength' => 50,
				],
			],
		]);

		$request = $this->getRequest([
			'login' => 'freediver',
		]);

		$appRequest = $route->match($request);

		$this->assertJsonParametersCount(1, $appRequest);
		$this->assertRequestHasParamWithValue('_login', 'freediver', $appRequest);
	}

	public function testQueryCannotOverrideRouteParameters()
	{
		$route = $this->getRoute(null);

		$request = $this->getRequest(
			null,
			'/api/item?presenter=Other&action=delete&method=DELETE&post[a]=1&files[b]=2&page=2'
		);

		$appRequest = $route->match($request);

		$this->tester->assertSame('Item', $appRequest['presenter']);
		$this->tester->assertSame('getItem', $appRequest['action']);
		$this->tester->assertSame('GET', $appRequest['method']);
		$this->tester->assertSame([], $appRequest['post']);
		$this->tester->assertSame([], $appRequest['files']);
		$this->tester->assertSame('2', $appRequest['page']);
	}

	public function testQueryCannotSupplyBodyParameters()
	{
		$route = $this->getRoute([
			'type' => 'object',
			'properties' => [
				'login' => [
					'type' => 'string',
					'maxLength' => 5,
				],
				'note' => [
					'type' => 'string',
				],
			],
		]);

		$request = $this->getRequest(
			['login' => 'abc'],
			'/api/item?_login=overridden&_note=' . str_repeat('x', 10) . '&_other=1'
		);

		$appRequest = $route->match($request);

		$this->tester->assertSame('abc', $appRequest['_login']);
		$this->tester->assertArrayNotHasKey('_note', $appRequest);
		$this->tester->assertArrayNotHasKey('_other', $appRequest);
	}

	public function testPathParameterStillWinsOverQuery()
	{
		$route = new ApiRoute('/api/item/<id>', 'Item', [
			'methods' => ['GET' => 'getItem'],
			'parameters' => ['id' => ['requirement' => '\d+']],
		]);

		$appRequest = $route->match($this->getRequest(null, '/api/item/5?id=abc'));

		$this->tester->assertSame('5', $appRequest['id']);
		$this->tester->assertNull($route->match($this->getRequest(null, '/api/item/abc')));
	}

	public function testQueryCannotTriggerSignal()
	{
		$route = $this->getRoute(null);

		$appRequest = $route->match($this->getRequest(null, '/api/item?do=delete&page=2'));

		$this->tester->assertArrayNotHasKey('do', $appRequest);
		$this->tester->assertSame('2', $appRequest['page']);
	}
}
