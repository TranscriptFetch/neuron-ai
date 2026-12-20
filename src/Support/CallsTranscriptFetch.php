<?php

declare(strict_types=1);

namespace TranscriptFetch\NeuronAI\Support;

use NeuronAI\Exceptions\HttpException;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\HttpClient\HttpRequest;
use NeuronAI\HttpClient\HttpResponse;
use NeuronAI\Tools\ToolOutput;
use TranscriptFetch\NeuronAI\TranscriptFetchToolkit;

use function array_filter;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function ltrim;
use function rtrim;

use const JSON_UNESCAPED_SLASHES;

/**
 * Sends one request to the TranscriptFetch API v2 and turns every failure into
 * a ToolOutput error the model can read, so an agent run never stops on a bad
 * link, a video without captions or an empty balance.
 */
trait CallsTranscriptFetch
{
    protected HttpClientInterface $httpClient;

    protected string $baseUrl = 'https://transcriptfetch.com/api/v2/';

    public function withBaseUrl(string $baseUrl): static
    {
        $this->baseUrl = $baseUrl;
        return $this;
    }

    /**
     * POST a JSON body. Null values are left out, so the API applies its defaults.
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>|ToolOutput the decoded envelope on success
     */
    protected function post(string $endpoint, array $body): array|ToolOutput
    {
        $body = array_filter($body, static fn (mixed $value): bool => $value !== null);

        return $this->send(HttpRequest::post($this->uri($endpoint), $body, $this->headers()));
    }

    /**
     * @return array<string, mixed>|ToolOutput the decoded envelope on success
     */
    protected function get(string $endpoint): array|ToolOutput
    {
        return $this->send(HttpRequest::get($this->uri($endpoint), $this->headers()));
    }

    /**
     * @return array<string, mixed>|ToolOutput
     */
    private function send(HttpRequest $request): array|ToolOutput
    {
        try {
            $response = $this->httpClient->request($request);
        } catch (HttpException $exception) {
            // Neuron's clients throw on 4xx and 5xx; the envelope is still in the response
            if (!$exception->response instanceof HttpResponse) {
                return ToolOutput::error('TranscriptFetch could not be reached: '.$exception->getMessage());
            }
            $response = $exception->response;
        }

        $envelope = json_decode($response->body, true);

        if (!$response->isSuccessful() || !is_array($envelope) || ($envelope['ok'] ?? null) === false) {
            return ToolOutput::error($this->describeFailure($response->statusCode, is_array($envelope) ? $envelope : null));
        }

        return $envelope;
    }

    /**
     * @param array<string, mixed>|null $envelope
     */
    private function describeFailure(int $status, ?array $envelope): string
    {
        $error = is_array($envelope['error'] ?? null) ? $envelope['error'] : [];
        $code = is_string($error['code'] ?? null) ? $error['code'] : "http_{$status}";
        $message = is_string($error['message'] ?? null) ? $error['message'] : "TranscriptFetch answered HTTP {$status}.";

        $text = "TranscriptFetch error {$code}: {$message}";

        // A captions-only miss names the request that would work, for example {"mode":"auto"}
        if (is_array($error['retry_with'] ?? null)) {
            $text .= ' Retry with: '.json_encode($error['retry_with'], JSON_UNESCAPED_SLASHES).'.';
        }

        return $text;
    }

    private function uri(string $endpoint): string
    {
        return rtrim($this->baseUrl, '/').'/'.ltrim($endpoint, '/');
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->key,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'transcriptfetch-neuron-ai/'.TranscriptFetchToolkit::VERSION,
        ];
    }
}
