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
use function is_numeric;
use function rawurlencode;
use function trim;

/**
 * @method static static make(string $key, ?HttpClientInterface $httpClient = null)
 */
class GetTranscriptJobTool extends Tool
{
    use CallsTranscriptFetch;

    protected string $name = 'get_transcript_job';

    protected ?string $description = 'Collect a transcript that was still being made when get_transcript returned. '.
        'Use it only with a job_id that get_transcript gave you. Free to check; the transcript is charged once, on delivery.';

    public function __construct(protected string $key, ?HttpClientInterface $httpClient = null)
    {
        $this->httpClient = $httpClient ?? new CurlHttpClient();
    }

    protected function properties(): array
    {
        return [
            new ToolProperty(
                name: 'job_id',
                type: PropertyType::STRING,
                description: 'The job_id get_transcript returned, such as asr_m3k1x9qz4vb2p7.',
                required: true,
            ),
            new ToolProperty(
                name: 'timestamps',
                type: PropertyType::BOOLEAN,
                description: 'true to start each line with its time, as [m:ss]. Default false.',
            ),
        ];
    }

    public function __invoke(string $job_id, bool $timestamps = false): string|ToolOutput
    {
        $job_id = trim($job_id);
        if ($job_id === '') {
            return ToolOutput::error('Give the job_id that get_transcript returned.');
        }

        $job = $this->get('transcripts/jobs/'.rawurlencode($job_id));
        if ($job instanceof ToolOutput) {
            return $job;
        }

        return match ($job['status'] ?? null) {
            'completed' => is_array($job['data'] ?? null)
                ? Format::transcript($job['data'], $timestamps)
                : ToolOutput::error('The job finished but returned no transcript.'),
            'failed' => ToolOutput::error('TranscriptFetch could not transcribe this video: '.($job['error']['message'] ?? 'the transcription failed.')),
            default => 'Still transcribing'.(is_numeric($job['progress']['percent'] ?? null) ? " ({$job['progress']['percent']}% done)" : '').
                '. Check again in a minute.',
        };
    }
}
