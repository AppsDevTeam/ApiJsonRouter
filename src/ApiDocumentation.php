<?php

namespace ADT\ApiJsonRouter;

class ApiDocumentation
{
	protected ?string $documentation = null;

	private string $title;

	protected array $calls;

	public function __construct(string $title, array $calls)
	{
		$this->title = $title;
		foreach ($calls as $call) {
			$this->addCall($call);
		}
	}

	/**
	 * @param array $call an array with following key values
	 * [
	 *     'path' => 'path/to/call',
	 *     'method' => 'GET/POST/PUT/...',
	 *     'description' => 'Human readable description of the call',
	 *     'title' => 'Title',
	 *     'body' => NULL || JSON Schema as parsed by json_decode
	 * ]
	 * @return $this
	 */
	public function addCall(array $call): self
	{
		$this->calls[] = $call;
		return $this;
	}

	public function createDocumentation(): void
	{
		$this->documentation = '# ' . $this->title . "\n\n";
		$first = true;
		foreach ($this->calls as $call) {
			if ($first) {
				$first = false;
			} else {
				$this->documentation .= "\n\n";
			}
			$this->documentCall($call);
		}
		$this->documentation .= "\n";
	}

	public function getDocumentation(bool $recreate = false): string
	{
		if ($recreate || $this->documentation === null) {
			$this->createDocumentation();
		}
		return $this->documentation;
	}

	protected function documentCall(array $call): void
	{
		// a route serving several methods may give its values per HTTP method (see RouteSpecification):
		// then every method gets its own section
		$methods = array_map('strtoupper', array_values((array) $call['method']));
		$perMethod = false;
		foreach (['title', 'description', 'parameters', 'body', 'response'] as $key) {
			if (isset($call[$key]) && is_array($call[$key]) && RouteSpecification::isMethodMap($call[$key])) {
				$perMethod = true;
			}
		}

		if (!$perMethod || count($methods) === 1) {
			$this->documentMethods($call, $methods, $methods[0]);
			return;
		}

		$first = true;
		foreach ($methods as $method) {
			if (!$first) {
				$this->documentation .= "\n\n";
			}
			$first = false;
			$this->documentMethods($call, [$method], $method);
		}
	}

	/**
	 * @param string[] $methods
	 */
	private function documentMethods(array $call, array $methods, string $method): void
	{
		$value = fn (string $key): mixed => RouteSpecification::valueForMethod($call, $key, $method);

		$this->documentation .= '## ' . $value('title') . "\n\n";
		$this->documentation .= $value('description') . "\n\n";
		$this->documentation .= "**URL**: `" . $call['path'] . "`\n\n";
		$this->documentation .= "**Method**: " . implode('|', $methods);

		foreach (['parameters' => 'Parameters', 'body' => 'Body', 'response' => 'Response'] as $key => $label) {
			$data = $value($key);
			if (!empty($data)) {
				$this->documentation .= "\n\n**" . $label . "**:\n\n```json\n"
					. json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
					. "\n```";
			}
		}
	}
}
