<?php

declare(strict_types=1);

namespace Unit;

use ADT\ApiJsonRouter\ApiDocumentation;

final class ApiDocumentationTest extends BaseUnit
{
	public function testGetDocumentation(): void
	{
		$apiDocumentation = new ApiDocumentation('Api', $this->getSpecification());

		$this->tester->assertNotEmpty($apiDocumentation->getDocumentation());
	}

	public function testPerMethodValuesGetOwnSections(): void
	{
		$apiDocumentation = new ApiDocumentation('Api', [[
			'path' => '/api/items/<id>',
			'method' => ['PUT', 'DELETE'],
			'title' => ['PUT' => 'Update an item', 'DELETE' => 'Delete an item'],
			'description' => ['PUT' => 'Updates.'],
			'body' => ['PUT' => ['type' => 'object']],
		]]);

		$documentation = $apiDocumentation->getDocumentation();

		$this->tester->assertStringContainsString("## Update an item\n\nUpdates.", $documentation);
		$this->tester->assertStringContainsString("## Delete an item", $documentation);
		$this->tester->assertStringContainsString("**Method**: DELETE", $documentation);
		$this->tester->assertStringNotContainsString('Array', $documentation);
		$this->tester->assertSame(1, substr_count($documentation, '**Body**'));
	}
}
