<?php

namespace ADT\ApiJsonRouter;

use ADT\ApiJsonRouter\Exception\ClientException;
use ADT\ApiJsonRouter\Exception\FormatInputException;
use ADT\ApiJsonRouter\Exception\FormatSchemaException;
use Nette;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Exceptions\DuplicateSchemaIdException;
use Opis\JsonSchema\Exceptions\ParseException;
use Opis\JsonSchema\Exceptions\UnresolvedException;
use Opis\JsonSchema\JsonPointer;
use Opis\JsonSchema\Validator;

class ApiRoute extends \Contributte\ApiRouter\ApiRoute
{
	private const ROUTE_PARAMETERS = ['presenter', 'action', 'method', 'post', 'files', 'do'];

	protected ?array $bodySchema;

	/**
	 * @param array|string $path Path being routed
	 * @param string $presenter Presenter
	 * @param array $data See parent constructor
	 * @param ?array $bodySchema JSON schema as returned when parsed by json_decode
	 */
	public function __construct(array|string $path, string $presenter, array $data, ?array $bodySchema = null)
	{
		parent::__construct(
			path: $path,
			presenter: $presenter,
			parameters: $data['parameters'] ?? [],
			methods: $data['methods'] ?? [],
			description: $data['description'] ?? null,
			method: $data['method'] ?? null,
			priority: $data['priority'] ?? 0,
			format: $data['format'] ?? 'json',
			example: $data['example'] ?? null,
			section: $data['section'] ?? null,
			tags: $data['tags'] ?? [],
			response_codes: $data['response_codes'] ?? [],
			disable: $data['disable'] ?? false,
		);
		$this->bodySchema = $bodySchema;
	}

	/**
	 * @throws FormatInputException
	 * @throws FormatSchemaException
	 */
	protected function verifyBodyFormat($body, array $schema): void
	{
		$validator = new Validator();
		$validator->resolver()->registerRaw(json_encode($schema));

		try {
			$result = $validator->validate($body, json_encode($schema));

			if (!$result->isValid()) {
				$formatter = new ErrorFormatter();
				$message = json_encode($formatter->format($result->error()), JSON_UNESCAPED_SLASHES);
				throw new FormatInputException($message);
			}

			return;
		} catch (ParseException $e) {
			$schemaErrorMessage = [JsonPointer::pathToString($e->schemaInfo()->path()) => [$e->getMessage()]];
		} catch (UnresolvedException $e) {
			$schemaErrorMessage = [JsonPointer::pathToString($e->getSchema()->info()->path()) => [$e->getMessage()]];
		} catch (DuplicateSchemaIdException $e) {
			$schemaErrorMessage = ['/' => $e->getMessage()];
		}

		throw new FormatSchemaException(json_encode($schemaErrorMessage, JSON_UNESCAPED_SLASHES));
	}

	/**
	 * @throws ClientException 405 when the path matches but the method does not (resolveMethod())
	 * @throws FormatInputException
	 * @throws FormatSchemaException
	 */
	public function match(Nette\Http\IRequest $httpRequest): ?array
	{
		$httpRequest = $this->withoutRouteParametersInQuery($httpRequest);
		if ($httpRequest === null) {
			return null;
		}

		$result = parent::match($httpRequest);

		if ($result === null || $this->bodySchema === null) {
			return $result;
		}

		$rawBody = $httpRequest->getRawBody();
		if (preg_match("/^\s*$/", $rawBody) === 1) {
			$rawBody = 'null';
		}

		$body = json_decode($rawBody);
		if (json_last_error() !== JSON_ERROR_NONE) {
			throw new FormatInputException('Input data is not valid JSON.');
		}
		$this->verifyBodyFormat($body, $this->bodySchema);
		if (isset($this->bodySchema['properties'])) {
			foreach ($this->bodySchema['properties'] as $key => $value) {
				if (isset($body->$key)) {
					$result["_$key"] = $body->$key;
				}
			}
		}

		return $result;
	}

	/**
	 * contributte/api-router merges the query over the values the route sets itself, so the query
	 * could switch the presenter and action (skipping the target route's schema and requirements),
	 * trigger a Nette signal (`do`) or supply body parameters (`_*`) that the JSON schema never validated.
	 */
	private function withoutRouteParametersInQuery(Nette\Http\IRequest $httpRequest): ?Nette\Http\IRequest
	{
		$query = $httpRequest->getQuery();
		$allowedQuery = array_filter(
			$query,
			fn($key) => !in_array($key, self::ROUTE_PARAMETERS, true) && !str_starts_with((string) $key, '_'),
			ARRAY_FILTER_USE_KEY
		);

		if ($allowedQuery === $query) {
			return $httpRequest;
		}

		if (!$httpRequest instanceof Nette\Http\Request) {
			return null;
		}

		return $httpRequest->withUrl($httpRequest->getUrl()->withQuery($allowedQuery));
	}

	/**
	 * @throws ClientException
	 */
	public function resolveMethod(Nette\Http\IRequest $request): string
	{
		if (!in_array($request->getMethod(), $this->getMethods(), true)) {
			throw new ClientException(
				'Allowed methods: ' . implode(', ', $this->getMethods())
				. '. Used method: ' . $request->getMethod() . '.',
				Nette\Http\IResponse::S405_MethodNotAllowed
			);
		}

		return $request->getMethod();
	}
}
