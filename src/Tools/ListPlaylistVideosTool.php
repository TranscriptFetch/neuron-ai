<?php

declare(strict_types=1);

namespace TranscriptFetch\NeuronAI\Tools;

use NeuronAI\HttpClient\Curl\CurlHttpClient;
use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\Tool;
use NeuronAI\Tools\ToolOutput;
use NeuronAI\Tools\ToolProperty;
use TranscriptFetch\NeuronAI\Support\CallsTranscriptFetch;
use TranscriptFetch\NeuronAI\Support\Format;

use function is_array;
use function trim;

/**
 * @method static static make(string $key, ?HttpClientInterface $httpClient = null)
 */
class ListPlaylistVideosTool extends Tool
{
    use CallsTranscriptFetch;

    protected string $name = 'list_playlist_videos';

    protected ?string $description = 'List the videos of a YouTube or TikTok playlist. '.
        'Returns JSON with one row per video (url, title, channel, duration in seconds) and a next_cursor for the next page. '.
        'Every row\'s url can be passed to get_transcript as it is.';

    public function __construct(protected string $key, ?HttpClientInterface $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new CurlHttpClient();
    }

    protected function properties(): array
    {
        return [
            new ToolProperty('playlist', PropertyType::STRING, 'YouTube playlist URL or PL... ID, or a TikTok playlist URL.', true),
            new ToolProperty('limit', PropertyType::INTEGER, 'Rows per page, 1 to 50. Default 5.'),
            new ToolProperty('cursor', PropertyType::STRING, 'next_cursor from the previous page. Leave it out for the first page.'),
        ];
    }

    public function __invoke(string $playlist, ?int $limit = null, ?string $cursor = null): string|ToolOutput
    {
        if (trim($playlist) === '') {
            return ToolOutput::error('Give a playlist URL or ID.');
        }

        $envelope = $this->post('transcripts/playlist', [
            'playlist' => trim($playlist),
            'limit' => $limit,
            'cursor' => $cursor,
        ]);

        if ($envelope instanceof ToolOutput) {
            return $envelope;
        }

        return is_array($envelope['data'] ?? null) ? Format::listing($envelope['data']) : ToolOutput::error('TranscriptFetch returned no videos.');
    }
}
