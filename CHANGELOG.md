# Changelog

## 1.0.1 (2026-12-20)

- The repository moved to github.com/TranscriptFetch/neuron-ai, matching the package name; links in the README and composer.json follow it.

## 1.0.0 (2026-12-20)

- `TranscriptFetchToolkit` with five tools: `get_transcript`, `get_transcript_job`, `search_videos`, `list_channel_videos` and `list_playlist_videos`.
- `GetTranscriptTool::captionsOnly()`, `withMode()` and `withPolling()`.
- API failures come back to the model as tool errors with TranscriptFetch's error code and message.
