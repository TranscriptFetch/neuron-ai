<?php

declare(strict_types=1);

namespace TranscriptFetch\NeuronAI\Tests;

use LogicException;
use NeuronAI\Exceptions\HttpException;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\HttpClient\StreamInterface;

use function array_shift;
use function json_encode;

/**
 * Answers queued responses in order and records every request. Like Neuron's
 * cURL client it throws HttpException for 4xx and 5xx unless told not to.
 */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var HttpRequest[] */
    public array $requests = [];

    /** @var array<int, HttpResponse|HttpException> */
    private array $queue = [];

    public function __construct(private readonly bool $throwOnError = true)
    {
    }

    /**
     * @param array<string, mixed> $body
     */
    public function reply(int $status, array $body): self
    {
        $this->queue[] = new HttpResponse($status, (string) json_encode($body));
        return $this;
    }

    public function failNetwork(string $reason): self
    {
        $this->queue[] = HttpException::networkError(HttpRequest::get('https://transcriptfetch.com'), $reason);
        return $this;
    }

    public function request(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? throw new LogicException('No response queued for '.$request->uri);

        if ($next instanceof HttpException) {
            throw $next;
        }
        if ($this->throwOnError && $next->statusCode >= 400) {
            throw HttpException::statusError($request, $next);
        }

        return $next;
    }

    public function stream(HttpRequest $request): StreamInterface
    {
        throw new LogicException('Streaming is not used by the TranscriptFetch tools.');
    }
}
