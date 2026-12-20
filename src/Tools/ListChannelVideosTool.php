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
class ListChannelVideosTool extends Tool
{
    use CallsTranscriptFetch;

    protected string $name = 'list_channel_videos';

    protected ?string $description = 'List the videos of a YouTube channel or a TikTok or Instagram profile, newest first. '.
        'Returns JSON with one row per video (url, title, duration in seconds, publishedAt, plays) and a next_cursor for the next page. '.
        'Every row\'s url can be passed to get_transcript as it is. A YouTube channel can also list its Shorts, live streams or playlists.';

    public function __construct(protected string $key, ?HttpClientInterface $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new CurlHttpClient();
    }

    protected function properties(): array
    {
        return [
            new ToolProperty('channel', PropertyType::STRING, 'YouTube @handle, channel URL or UC... ID; TikTok profile URL (tiktok.com/@user); Instagram profile URL (instagram.com/user/).', true),
            new ToolProperty('tab', PropertyType::STRING, 'YouTube only. videos (default), shorts, live, or playlists and podcasts to list its playlists instead.', false, ['videos', 'shorts', 'live', 'playlists', 'podcasts']),
            new ToolProperty('sort', PropertyType::STRING, 'YouTube only. newest (default), popular or oldest.', false, ['newest', 'popular', 'oldest']),
            new ToolProperty('query', PropertyType::STRING, 'YouTube only. Search inside this channel instead of listing its latest uploads.'),
            new ToolProperty('limit', PropertyType::INTEGER, 'Rows per page, 1 to 50. Default 5.'),
            new ToolProperty('cursor', PropertyType::STRING, 'next_cursor from the previous page, with the same options. Leave it out for the first page.'),
        ];
    }

    public function __invoke(
        string $channel,
        ?string $tab = null,
        ?string $sort = null,
        ?string $query = null,
        ?int $limit = null,
        ?string $cursor = null,
    ): string|ToolOutput {
        if (trim($channel) === '') {
            return ToolOutput::error('Give a channel or profile.');
        }

        $envelope = $this->post('transcripts/channel', [
            'channel' => trim($channel),
            'tab' => $tab,
            'sort' => $sort,
            'query' => $query,
            'limit' => $limit,
            'cursor' => $cursor,
        ]);

        if ($envelope instanceof ToolOutput) {
            return $envelope;
        }

        return is_array($envelope['data'] ?? null) ? Format::listing($envelope['data']) : ToolOutput::error('TranscriptFetch returned no videos.');
    }
}
