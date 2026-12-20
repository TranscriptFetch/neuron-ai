<?php

declare(strict_types=1);

namespace TranscriptFetch\NeuronAI;

use NeuronAI\HttpClient\HttpClientInterface;
use NeuronAI\Tools\Toolkits\AbstractToolkit;
use TranscriptFetch\NeuronAI\Tools\GetTranscriptJobTool;
use TranscriptFetch\NeuronAI\Tools\GetTranscriptTool;
use TranscriptFetch\NeuronAI\Tools\ListChannelVideosTool;
use TranscriptFetch\NeuronAI\Tools\ListPlaylistVideosTool;
use TranscriptFetch\NeuronAI\Tools\SearchVideosTool;

/**
 * YouTube, TikTok and Instagram transcripts, video search, channels and
 * playlists for Neuron AI agents, through the TranscriptFetch API.
 *
 * @method static static make(string $key, ?HttpClientInterface $httpClient = null)
 */
class TranscriptFetchToolkit extends AbstractToolkit
{
    public const VERSION = '1.0.1';

    /**
     * @param string $key TranscriptFetch API key (tf_live_...), from https://transcriptfetch.com/dashboard
     */
    public function __construct(
        protected string $key,
        protected ?HttpClientInterface $httpClient = null,
    ) {
    }

    public function guidelines(): ?string
    {
        return <<<GUIDELINES
            These tools read online videos through TranscriptFetch. To answer a question about a video, call get_transcript
            with its link; it works for YouTube, TikTok and Instagram videos and direct media file URLs. To find videos, use
            search_videos; to go through a creator's uploads, list_channel_videos; for a playlist, list_playlist_videos. Every
            url these listings return can be passed to get_transcript as it is. Listings are paged: pass next_cursor back only
            when you need more rows. Fetch only the transcripts you need, since each successful call spends credits on the
            account (failures are free). If get_transcript says a transcription is still running, collect it later with
            get_transcript_job and the job_id it gave you.
            GUIDELINES;
    }

    public function provide(): array
    {
        return [
            GetTranscriptTool::make($this->key, $this->httpClient),
            GetTranscriptJobTool::make($this->key, $this->httpClient),
            SearchVideosTool::make($this->key, $this->httpClient),
            ListChannelVideosTool::make($this->key, $this->httpClient),
            ListPlaylistVideosTool::make($this->key, $this->httpClient),
        ];
    }
}
