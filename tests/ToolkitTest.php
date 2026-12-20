<?php

declare(strict_types=1);

namespace TranscriptFetch\NeuronAI\Tests;

use NeuronAI\Tools\ToolInterface;
use NeuronAI\Tools\ToolOutput;
use PHPUnit\Framework\TestCase;
use TranscriptFetch\NeuronAI\Tools\GetTranscriptJobTool;
use TranscriptFetch\NeuronAI\Tools\GetTranscriptTool;
use TranscriptFetch\NeuronAI\Tools\ListChannelVideosTool;
use TranscriptFetch\NeuronAI\Tools\ListPlaylistVideosTool;
use TranscriptFetch\NeuronAI\Tools\SearchVideosTool;
use TranscriptFetch\NeuronAI\TranscriptFetchToolkit;

use function array_keys;
use function array_map;
use function json_decode;

final class ToolkitTest extends TestCase
{
    private const TRANSCRIPT = [
        'kind' => 'transcript',
        'video_id' => 'dQw4w9WgXcQ',
        'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'platform' => 'youtube',
        'title' => 'Example video',
        'channel' => 'Example Channel',
        'duration' => 213,
        'language' => 'en',
        'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/mqdefault.jpg',
        'source' => 'captions',
        'text' => "We're no strangers to love\nYou know the rules",
        'segments' => [
            ['start' => 18.64, 'duration' => 3.24, 'text' => "We're no strangers to love"],
            ['start' => 22.6, 'duration' => 3.0, 'text' => 'You know the rules'],
        ],
    ];

    private function run_(ToolInterface $tool, array $inputs): string|ToolOutput
    {
        $tool->setInputs($inputs);
        $tool->execute();
        return $tool->getResult();
    }

    public function test_the_toolkit_provides_five_tools_with_their_names(): void
    {
        $tools = TranscriptFetchToolkit::make('tf_test')->tools();

        $this->assertSame(
            ['get_transcript', 'get_transcript_job', 'search_videos', 'list_channel_videos', 'list_playlist_videos'],
            array_map(static fn (ToolInterface $tool): string => $tool->getName(), $tools)
        );
        $this->assertNotEmpty(TranscriptFetchToolkit::make('tf_test')->guidelines());

        foreach ($tools as $tool) {
            $schema = $tool->getInputSchema();
            $this->assertSame('object', $schema['type']);
            $this->assertNotEmpty($schema['required'], $tool->getName().' has a required input');
        }
    }

    public function test_get_transcript_posts_the_video_with_the_key_and_returns_header_and_text(): void
    {
        $http = (new FakeHttpClient())->reply(200, ['ok' => true, 'data' => self::TRANSCRIPT]);

        $result = $this->run_(GetTranscriptTool::make('tf_test', $http), ['video' => 'dQw4w9WgXcQ']);

        $request = $http->requests[0];
        $this->assertSame('https://transcriptfetch.com/api/v2/transcripts/video', $request->uri);
        $this->assertSame('Bearer tf_test', $request->headers['Authorization']);
        $this->assertStringStartsWith('transcriptfetch-neuron-ai/', $request->headers['User-Agent']);
        $this->assertSame(['video' => 'dQw4w9WgXcQ', 'timestamps' => false], $request->body);

        $this->assertIsString($result);
        $this->assertStringContainsString('Title: Example video', $result);
        $this->assertStringContainsString('Duration: 3:33', $result);
        $this->assertStringContainsString("Transcript:\nWe're no strangers to love", $result);
    }

    public function test_timestamps_put_the_time_before_each_line(): void
    {
        $http = (new FakeHttpClient())->reply(200, ['ok' => true, 'data' => self::TRANSCRIPT]);

        $result = $this->run_(GetTranscriptTool::make('tf_test', $http), ['video' => 'dQw4w9WgXcQ', 'timestamps' => true, 'language' => 'original']);

        $this->assertSame(['video' => 'dQw4w9WgXcQ', 'language' => 'original', 'timestamps' => true], $http->requests[0]->body);
        $this->assertStringContainsString("[0:18] We're no strangers to love\n[0:22] You know the rules", $result);
    }

    public function test_an_api_error_becomes_a_tool_error_the_model_can_read(): void
    {
        foreach ([true, false] as $throwOnError) {
            $http = (new FakeHttpClient($throwOnError))->reply(422, [
                'ok' => false,
                'error' => ['code' => 'no_captions', 'message' => 'This video has no captions.', 'retry_with' => ['mode' => 'auto']],
            ]);

            $result = $this->run_(GetTranscriptTool::make('tf_test', $http), ['video' => 'abcdefghijk', 'mode' => 'captions']);

            $this->assertInstanceOf(ToolOutput::class, $result);
            $this->assertTrue($result->isError());
            $this->assertSame('TranscriptFetch error no_captions: This video has no captions. Retry with: {"mode":"auto"}.', $result->getText());
        }
    }

    public function test_a_network_failure_is_a_tool_error_not_an_exception(): void
    {
        $http = (new FakeHttpClient())->failNetwork('Could not resolve host');

        $result = $this->run_(SearchVideosTool::make('tf_test', $http), ['query' => 'php agents']);

        $this->assertInstanceOf(ToolOutput::class, $result);
        $this->assertTrue($result->isError());
        $this->assertStringContainsString('could not be reached', $result->getText());
    }

    public function test_a_transcription_job_is_polled_until_it_completes(): void
    {
        $http = (new FakeHttpClient())
            ->reply(202, ['ok' => true, 'status' => 'processing', 'job_id' => 'asr_123', 'poll_url' => '/api/v2/transcripts/jobs/asr_123', 'data' => ['kind' => 'transcript_job']])
            ->reply(200, ['ok' => true, 'status' => 'processing', 'job_id' => 'asr_123', 'progress' => ['percent' => 40]])
            ->reply(200, ['ok' => true, 'status' => 'completed', 'job_id' => 'asr_123', 'data' => ['source' => 'audio'] + self::TRANSCRIPT]);

        $tool = new class('tf_test', $http) extends GetTranscriptTool {
            protected function pause(int $seconds): void
            {
            }
        };

        $result = $this->run_($tool->withPolling(30), ['video' => 'https://www.tiktok.com/@user/video/1']);

        $this->assertSame('https://transcriptfetch.com/api/v2/transcripts/jobs/asr_123', $http->requests[1]->uri);
        $this->assertStringContainsString('Source: audio (AI transcription)', $result);
        $this->assertCount(3, $http->requests);
    }

    public function test_a_job_still_running_hands_the_model_its_job_id(): void
    {
        $http = (new FakeHttpClient())
            ->reply(202, ['ok' => true, 'status' => 'processing', 'job_id' => 'asr_456', 'data' => ['kind' => 'transcript_job']]);

        $result = $this->run_(GetTranscriptTool::make('tf_test', $http)->withPolling(0), ['video' => 'abcdefghijk']);

        $this->assertIsString($result);
        $this->assertStringContainsString('job_id: asr_456', $result);
        $this->assertStringContainsString('get_transcript_job', $result);

        $http->reply(200, ['ok' => true, 'status' => 'completed', 'job_id' => 'asr_456', 'data' => self::TRANSCRIPT]);
        $collected = $this->run_(GetTranscriptJobTool::make('tf_test', $http), ['job_id' => 'asr_456']);
        $this->assertStringContainsString('Title: Example video', $collected);
    }

    public function test_captions_only_pins_the_mode_and_hides_it_from_the_model(): void
    {
        $http = (new FakeHttpClient())->reply(200, ['ok' => true, 'data' => self::TRANSCRIPT]);
        $tool = GetTranscriptTool::make('tf_test', $http);
        $this->assertArrayHasKey('mode', $tool->getInputSchema()['properties']);

        $tool->captionsOnly();
        $this->assertSame(['video', 'language', 'timestamps'], array_keys($tool->getInputSchema()['properties']));

        $this->run_($tool, ['video' => 'abcdefghijk']);
        $this->assertSame('captions', $http->requests[0]->body['mode']);
    }

    public function test_listings_send_only_the_options_given_and_return_json_with_the_cursor(): void
    {
        $page = ['kind' => 'video_list', 'platform' => 'tiktok', 'videos' => [['url' => 'https://www.tiktok.com/@a/video/1', 'title' => 'café']], 'next_cursor' => 'abc'];

        $http = (new FakeHttpClient())->reply(200, ['ok' => true, 'data' => $page]);
        $result = $this->run_(SearchVideosTool::make('tf_test', $http), ['query' => 'php agents', 'platform' => 'tiktok', 'limit' => 3]);
        $this->assertSame(['query' => 'php agents', 'platform' => 'tiktok', 'limit' => 3], $http->requests[0]->body);
        $this->assertSame($page, json_decode($result, true));
        $this->assertStringContainsString('"url":"https://www.tiktok.com/@a/video/1"', $result);

        $http->reply(200, ['ok' => true, 'data' => $page]);
        $this->run_(ListChannelVideosTool::make('tf_test', $http), ['channel' => '@lexfridman', 'tab' => 'shorts']);
        $this->assertSame('https://transcriptfetch.com/api/v2/transcripts/channel', $http->requests[1]->uri);
        $this->assertSame(['channel' => '@lexfridman', 'tab' => 'shorts'], $http->requests[1]->body);

        $http->reply(200, ['ok' => true, 'data' => $page]);
        $this->run_(ListPlaylistVideosTool::make('tf_test', $http), ['playlist' => 'PL123', 'cursor' => 'abc']);
        $this->assertSame(['playlist' => 'PL123', 'cursor' => 'abc'], $http->requests[2]->body);
    }

    public function test_the_readme_options_work_through_the_toolkit(): void
    {
        $http = (new FakeHttpClient())->reply(200, ['ok' => true, 'data' => self::TRANSCRIPT]);

        $tools = TranscriptFetchToolkit::make('tf_test', $http)
            ->with(GetTranscriptTool::class, fn (GetTranscriptTool $tool): ToolInterface => $tool->captionsOnly())
            ->only([GetTranscriptTool::class, SearchVideosTool::class])
            ->tools();

        $this->assertSame(['get_transcript', 'search_videos'], array_map(static fn (ToolInterface $tool): string => $tool->getName(), $tools));
        $this->run_($tools[0], ['video' => 'abcdefghijk']);
        $this->assertSame('captions', $http->requests[0]->body['mode']);
    }
}
