<?php

declare(strict_types=1);

namespace CCT\SDK\Client;

use CCT\SDK\Client\Options\Options;
use CCT\SDK\Exception\ApiRequestException;
use CCT\SDK\Exception\InvalidStatusCodeException;
use CCT\SDK\Exception\NotFoundException;
use CCT\SDK\Exception\SerializationErrorException;
use CCT\SDK\Infrastructure\Assert\Exception\AssertionFailedException;
use CCT\SDK\Infrastructure\ValueObject\AbstractUrlOption;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Exception\InvalidUuidStringException;

abstract class AbstractServiceClient
{
    public function __construct(protected readonly Options $options, protected readonly Client $client)
    {
    }

    protected function listResources(string $uri): array
    {
        $request = new Request('GET', $uri);

        return $this->sendJsonRequest($request, 200);
    }

    abstract public function host(): AbstractUrlOption;

    protected function sendJsonRequest(Request $request, int|array $expectedStatusCode, array $options = []): array
    {
        $request->withAddedHeader('Content-Type', 'application/json');

        $response = $this->sentRequest($request, $expectedStatusCode, $options);

        return json_decode($response->getBody()->getContents(), true, 512, JSON_THROW_ON_ERROR);
    }

    protected function sentRequest(Request $request, int|array $expectedStatusCode, array $options = []): MessageInterface
    {
        $requestWithHost = $request->withUri(
            $request->getUri()
                ->withScheme($this->host()->scheme())
                ->withHost($this->host()->host())
                ->withPort($this->host()->port())
        );

        try {
            $response = $this->client->send($requestWithHost, $this->withDefaultOptions($options));
        } catch (ClientExceptionInterface $exception) {
            throw ApiRequestException::createFrom($exception);
        }
        $expectedStatusCodes = is_array($expectedStatusCode) ? $expectedStatusCode : [$expectedStatusCode];
        if (!in_array($response->getStatusCode(), $expectedStatusCodes, true)) {
            throw InvalidStatusCodeException::create($expectedStatusCodes, $response->getStatusCode(), $response->getBody()->getContents());
        }

        return $response;
    }

    /**
     * @template T
     *
     * @param callable(mixed): T $factory Internal response factory; receives objects and lists distinctly.
     *
     * @return T
     */
    protected function readResponse(Request $request, callable $factory): mixed
    {
        /** @var ResponseInterface $response */
        $response = $this->sentRequest($request, [200, 404]);
        if ($response->getStatusCode() === 404) {
            throw new NotFoundException('The requested resource was not found.', 404);
        }

        $body = $response->getBody()->getContents();
        try {
            $data = json_decode($body, false, 512, JSON_THROW_ON_ERROR);

            return $factory($data);
        } catch (\JsonException|\UnexpectedValueException|AssertionFailedException|InvalidUuidStringException $exception) {
            throw SerializationErrorException::createFrom($exception);
        }
    }

    private function withDefaultOptions(array $options): array
    {
        return array_merge(
            [
                RequestOptions::DEBUG => $this->options->debug,
                RequestOptions::HTTP_ERRORS => false,
            ],
            $options
        );
    }
}
