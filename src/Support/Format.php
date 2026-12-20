<?php

declare(strict_types=1);

namespace TranscriptFetch\NeuronAI\Support;

use function floor;
use function implode;
use function intdiv;
use function is_array;
use function is_numeric;
use function is_string;
use function preg_replace;
use function json_encode;
use function sprintf;
use function trim;

use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Turns API answers into text a model reads cheaply: a transcript as a short
 * header plus the words, a listing as compact JSON whose urls the other tools
 * accept as they are.
 */
final class Format
{
    /**
     * @param array<string, mixed> $transcript the data object of a transcript answer
     */
    public static function transcript(array $transcript, bool $timestamps = false): string
    {
        $lines = [];

        foreach ([
            'Title' => $transcript['title'] ?? null,
            'Channel' => $transcript['channel'] ?? null,
            'Platform' => $transcript['platform'] ?? null,
            'URL' => $transcript['url'] ?? null,
            'Duration' => is_numeric($transcript['duration'] ?? null) ? self::clock((float) $transcript['duration']) : null,
            'Language' => $transcript['language'] ?? null,
            'Source' => ($transcript['source'] ?? null) === 'audio' ? 'audio (AI transcription)' : ($transcript['source'] ?? null),
        ] as $label => $value) {
            if (is_string($value) && $value !== '') {
                $lines[] = "{$label}: {$value}";
            }
        }

        $lines[] = '';
        $lines[] = 'Transcript:';
        $lines[] = $timestamps && is_array($transcript['segments'] ?? null) && $transcript['segments'] !== []
            ? self::segments($transcript['segments'])
            : trim((string) ($transcript['text'] ?? ''));

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $data the data object of a listing answer
     */
    public static function listing(array $data): string
    {
        return (string) json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );
    }

    public static function clock(float $seconds): string
    {
        $total = (int) floor($seconds);
        $hours = intdiv($total, 3600);
        $minutes = intdiv($total % 3600, 60);
        $rest = $total % 60;

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $rest)
            : sprintf('%d:%02d', $minutes, $rest);
    }

    /**
     * @param array<int, mixed> $segments
     */
    private static function segments(array $segments): string
    {
        $lines = [];

        foreach ($segments as $segment) {
            if (!is_array($segment) || !is_string($segment['text'] ?? null)) {
                continue;
            }
            $start = is_numeric($segment['start'] ?? null) ? self::clock((float) $segment['start']) : '?';
            // Caption lines can carry their own line breaks; one segment stays one line
            $lines[] = "[{$start}] ".trim((string) preg_replace('/\s+/u', ' ', $segment['text']));
        }

        return implode("\n", $lines);
    }
}
