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
class SearchVideosTool extends Tool
{
    use CallsTranscriptFetch;

    protected string $name = 'search_videos';

    protected ?string $description = 'Search YouTube (default), TikTok or Instagram for videos by keyword. '.
        'Returns JSON with one row per video (url, title, channel, duration in seconds, publishedAt, plays) and a next_cursor for the next page. '.
        'Every row\'s url can be passed to get_transcript as it is. On YouTube it can also find channels or playlists.';

    public function __construct(protected string $key, ?HttpClientInterface $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new CurlHttpClient();
    }

    protected function properties(): array
    {
        return [
            new ToolProperty('query', PropertyType::STRING, 'What to search for.', true),
            new ToolProperty('platform', PropertyType::STRING, 'Where to search: youtube (default), tiktok or instagram.', false, ['youtube', 'tiktok', 'instagram']),
            new ToolProperty('type', PropertyType::STRING, 'YouTube only. video (default), channel or playlist.', false, ['video', 'channel', 'playlist']),
            new ToolProperty('upload_date', PropertyType::STRING, 'YouTube videos only. Keep videos uploaded within the last hour, today, this week, this month or this year.', false, ['hour', 'today', 'week', 'month', 'year']),
            new ToolProperty('duration', PropertyType::STRING, 'YouTube videos only. short (under 4 minutes), medium (4 to 20) or long (over 20).', false, ['short', 'medium', 'long']),
            new ToolProperty('sort', PropertyType::STRING, 'YouTube only. relevance (default) or views (most viewed first).', false, ['relevance', 'views']),
            new ToolProperty('limit', PropertyType::INTEGER, 'Rows per page, 1 to 50. Default 5.'),
            new ToolProperty('cursor', PropertyType::STRING, 'next_cursor from the previous page, with the same query and options. Leave it out for the first page.'),
        ];
    }

    public function __invoke(
        string $query,
        ?string $platform = null,
        ?string $type = null,
        ?string $upload_date = null,
        ?string $duration = null,
        ?string $sort = null,
        ?int $limit = null,
        ?string $cursor = null,
    ): string|ToolOutput {
        if (trim($query) === '') {
            return ToolOutput::error('Give a search query.');
        }

        $envelope = $this->post('transcripts/search', [
            'query' => trim($query),
            'platform' => $platform,
            'type' => $type,
            'upload_date' => $upload_date,
            'duration' => $duration,
            'sort' => $sort,
            'limit' => $limit,
            'cursor' => $cursor,
        ]);

        if ($envelope instanceof ToolOutput) {
            return $envelope;
        }

        return is_array($envelope['data'] ?? null) ? Format::listing($envelope['data']) : ToolOutput::error('TranscriptFetch returned no results.');
    }
}
