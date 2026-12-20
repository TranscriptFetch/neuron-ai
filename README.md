# TranscriptFetch toolkit for Neuron AI

[![Tests](https://github.com/TranscriptFetch/neuron-ai-transcriptfetch/actions/workflows/tests.yml/badge.svg)](https://github.com/TranscriptFetch/neuron-ai-transcriptfetch/actions/workflows/tests.yml)
[![Packagist](https://img.shields.io/packagist/v/transcriptfetch/neuron-ai)](https://packagist.org/packages/transcriptfetch/neuron-ai)

Give your [Neuron AI](https://docs.neuron-ai.dev) agents the words of any YouTube, TikTok or Instagram video. This toolkit adds five tools backed by the [TranscriptFetch](https://transcriptfetch.com/?utm_source=github&utm_medium=integration&utm_campaign=neuron-ai-transcriptfetch) API: transcripts (with AI transcription when a video has no captions), video search, channel and profile listings, and playlists.

```bash
composer require transcriptfetch/neuron-ai
export TRANSCRIPTFETCH_API_KEY="tf_live_..."   # free key: https://transcriptfetch.com/sign-up
```

Requires PHP 8.1+ and Neuron AI 4.x. A new account gets 50 free credits, once.

## Add it to an agent

```php
<?php

namespace App\Neuron;

use NeuronAI\Agent\Agent;
use NeuronAI\Chat\Messages\SystemMessage;
use NeuronAI\Providers\AIProviderInterface;
use NeuronAI\Providers\Anthropic\Anthropic;
use TranscriptFetch\NeuronAI\TranscriptFetchToolkit;

class VideoResearchAgent extends Agent
{
    protected function provider(): AIProviderInterface
    {
        return new Anthropic(
            key: getenv('ANTHROPIC_API_KEY'),
            model: 'claude-sonnet-5-5',
        );
    }

    protected function instructions(): SystemMessage
    {
        return new SystemMessage('You research online videos and answer with quotes and timestamps.');
    }

    protected function tools(): array
    {
        return [
            TranscriptFetchToolkit::make(getenv('TRANSCRIPTFETCH_API_KEY')),
        ];
    }
}
```

```php
use NeuronAI\Chat\Messages\UserMessage;

$response = VideoResearchAgent::make()->chat(
    new UserMessage('What are the three main points of https://www.youtube.com/watch?v=aircAruvnKk ?')
)->getMessage();

echo $response->getContent();
```

## The tools

| Tool | What it does |
|---|---|
| `get_transcript` | The transcript of one video: YouTube URL or video ID, TikTok URL, Instagram URL, or a direct media file URL. Returns title, channel, length, language and the text, optionally with `[m:ss]` timestamps. On YouTube, `language: "original"` returns the language spoken in the video instead of a dub. |
| `get_transcript_job` | Collects a transcript that was still being made when `get_transcript` returned (long videos transcribed from audio). |
| `search_videos` | Keyword search on YouTube (default), TikTok or Instagram. On YouTube, filters by upload date and length, sorts by views, and finds channels or playlists. |
| `list_channel_videos` | A YouTube channel's or a TikTok or Instagram profile's videos, newest first. YouTube also lists Shorts, live streams and playlists, and searches inside a channel. |
| `list_playlist_videos` | The videos of a YouTube or TikTok playlist. |

Listings come back as compact JSON with a `next_cursor` for the next page, and every row's `url` can be passed straight to `get_transcript`.

## Options

Read captions only, so the agent never starts a paid audio transcription:

```php
use NeuronAI\Tools\ToolInterface;
use TranscriptFetch\NeuronAI\Tools\GetTranscriptTool;

TranscriptFetchToolkit::make($key)
    ->with(GetTranscriptTool::class, fn (GetTranscriptTool $tool): ToolInterface => $tool->captionsOnly());
```

Wait longer (or not at all) for audio transcriptions before handing the agent a job id; the default is 90 seconds:

```php
TranscriptFetchToolkit::make($key)
    ->with(GetTranscriptTool::class, fn (GetTranscriptTool $tool): ToolInterface => $tool->withPolling(maxWaitSeconds: 180));
```

Keep only the tools you need:

```php
use TranscriptFetch\NeuronAI\Tools\GetTranscriptTool;
use TranscriptFetch\NeuronAI\Tools\SearchVideosTool;

TranscriptFetchToolkit::make($key)->only([GetTranscriptTool::class, SearchVideosTool::class]);
```

Each tool also works on its own, for example `GetTranscriptTool::make($key)`, and takes any Neuron `HttpClientInterface` as its second argument.

## Credits and errors

- A transcript from captions costs 1 credit, and so does each page of a listing. AI transcription of a video without captions costs 1 credit per started 5 minutes of audio, charged once, on delivery. Failed requests are free. See [pricing](https://transcriptfetch.com/pricing?utm_source=github&utm_medium=integration&utm_campaign=neuron-ai-transcriptfetch).
- Failures come back to the model as tool errors with TranscriptFetch's error code and message (a missing caption language lists the ones the video has), so an agent run carries on instead of throwing. Error codes are documented at [transcriptfetch.com/docs/errors](https://transcriptfetch.com/docs/errors).

## Tests

```bash
composer install
composer test
```

The tests use a fake HTTP client, so they need no API key.

## About TranscriptFetch

TranscriptFetch: one transcript API for YouTube, TikTok and Instagram, from one video to whole channels.

- [API docs](https://transcriptfetch.com/docs?utm_source=github&utm_medium=integration&utm_campaign=neuron-ai-transcriptfetch)
- Other ways to use it: a hosted [MCP server](https://github.com/TranscriptFetch/youtube-tiktok-instagram-transcript-mcp), SDKs for [Python](https://github.com/TranscriptFetch/youtube-transcript-api-python) and [Node.js](https://github.com/TranscriptFetch/transcript-api-node), a [LangChain loader](https://github.com/TranscriptFetch/langchain-transcriptfetch) and an [n8n node](https://github.com/TranscriptFetch/n8n-nodes-transcriptfetch).
- Support: support@transcriptfetch.com

## License

MIT
