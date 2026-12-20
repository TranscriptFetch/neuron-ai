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

use function in_array;
use function is_array;
use function is_string;
use function max;
use function rawurlencode;
use function sleep;
use function time;
use function trim;

/**
 * @method static static make(string $key, ?HttpClientInterface $httpClient = null)
 */
class GetTranscriptTool extends Tool
{
    use CallsTranscriptFetch;

    public const MODES = ['captions', 'auto', 'audio'];

    protected string $name = 'get_transcript';

    protected ?string $description = 'Get the transcript of one video: a YouTube URL or 11-character video ID, a TikTok or Instagram URL, '.
        'or a direct media file URL (mp4, mp3, wav). Returns the title, channel, length, language and the full text. '.
        'Use it to answer questions about what a video says, to summarize it or to quote it.';

    /** Pinned by the developer with captionsOnly() or withMode(); the model cannot change it. */
    protected ?string $pinnedMode = null;

    protected int $maxWaitSeconds = 90;

    protected int $pollIntervalSeconds = 5;

    public function __construct(protected string $key, ?HttpClientInterface $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new CurlHttpClient();
    }

    protected function properties(): array
    {
        $properties = [
            new ToolProperty(
                name: 'video',
                type: PropertyType::STRING,
                description: 'The video: YouTube URL or video ID (dQw4w9WgXcQ), TikTok URL, Instagram URL, or a direct media file URL.',
                required: true,
            ),
            new ToolProperty(
                name: 'language',
                type: PropertyType::STRING,
                description: 'YouTube only. "original" for the language spoken in the video (never a dub or translation), '.
                    'or a caption language code such as "es" or "pt-BR". Leave it out for the default track.',
            ),
            new ToolProperty(
                name: 'timestamps',
                type: PropertyType::BOOLEAN,
                description: 'true to start each line with its time, as [m:ss], when you need to cite or link a moment. Default false.',
            ),
        ];

        if ($this->pinnedMode === null) {
            $properties[] = new ToolProperty(
                name: 'mode',
                type: PropertyType::STRING,
                description: 'Where the words come from. "auto" (default) reads the captions and transcribes the audio with AI when there are none; '.
                    '"captions" reads existing captions only and never pays for audio; "audio" always transcribes the audio. '.
                    'AI transcription costs more credits than captions.',
                enum: self::MODES,
            );
        }

        return $properties;
    }

    public function __invoke(string $video, ?string $language = null, bool $timestamps = false, ?string $mode = null): string|ToolOutput
    {
        $video = trim($video);
        if ($video === '') {
            return ToolOutput::error('Give a video URL or a YouTube video ID.');
        }

        $mode = $this->pinnedMode ?? $mode;
        if ($mode !== null && !in_array($mode, self::MODES, true)) {
            return ToolOutput::error('mode must be one of: captions, auto, audio.');
        }

        $language = is_string($language) && trim($language) !== '' ? trim($language) : null;

        $envelope = $this->post('transcripts/video', [
            'video' => $video,
            'mode' => $mode,
            'language' => $language,
            'timestamps' => $timestamps,
        ]);

        if ($envelope instanceof ToolOutput) {
            return $envelope;
        }

        // Long media, or audio transcription still running after the API's own wait, answers with a job
        if (($envelope['status'] ?? null) === 'processing') {
            return $this->waitForJob($envelope, $timestamps);
        }

        return is_array($envelope['data'] ?? null)
            ? Format::transcript($envelope['data'], $timestamps)
            : ToolOutput::error('TranscriptFetch returned no transcript.');
    }

    /**
     * Read existing captions only, so the agent never starts a paid audio transcription.
     */
    public function captionsOnly(): static
    {
        return $this->withMode('captions');
    }

    /**
     * Pin the mode for every call and hide the mode option from the model.
     */
    public function withMode(string $mode): static
    {
        $this->pinnedMode = in_array($mode, self::MODES, true) ? $mode : 'auto';
        // Rebuild the schema without the mode option, even if it was read already
        $this->properties = [];
        return $this;
    }

    /**
     * How long to wait for an audio transcription job before handing the model
     * its job_id to collect later with get_transcript_job. 0 returns at once.
     */
    public function withPolling(int $maxWaitSeconds, int $intervalSeconds = 5): static
    {
        $this->maxWaitSeconds = max(0, $maxWaitSeconds);
        $this->pollIntervalSeconds = max(1, $intervalSeconds);
        return $this;
    }

    /**
     * @param array<string, mixed> $envelope a processing answer
     */
    protected function waitForJob(array $envelope, bool $timestamps): string|ToolOutput
    {
        $jobId = $envelope['job_id'] ?? ($envelope['data']['job_id'] ?? null);
        if (!is_string($jobId) || $jobId === '') {
            return ToolOutput::error('TranscriptFetch started a transcription but returned no job id. Try the same request again in a minute.');
        }

        $deadline = time() + $this->maxWaitSeconds;

        while (time() < $deadline) {
            $this->pause($this->pollIntervalSeconds);

            $job = $this->get('transcripts/jobs/'.rawurlencode($jobId));
            if ($job instanceof ToolOutput) {
                return $job;
            }

            $status = $job['status'] ?? null;
            if ($status === 'completed' && is_array($job['data'] ?? null)) {
                return Format::transcript($job['data'], $timestamps);
            }
            if ($status === 'failed') {
                $message = $job['error']['message'] ?? 'the transcription failed.';
                return ToolOutput::error('TranscriptFetch could not transcribe this video: '.$message);
            }
        }

        return "The audio of this video is still being transcribed (job_id: {$jobId}). ".
            'Call get_transcript_job with this job_id in a minute or two to collect the transcript; it is charged once, on delivery.';
    }

    protected function pause(int $seconds): void
    {
        sleep($seconds);
    }
}
