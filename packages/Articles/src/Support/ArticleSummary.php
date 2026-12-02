<?php

namespace Articles\Support;

use Illuminate\Support\Str;
use Submissions\Models\Submission;
use Submissions\Support\ContentRenderer;

/**
 * DEMO ONLY: "AI summary" built from the paper's own structure, no model or API call.
 *
 * Structure (the same shape a real LLM call would be asked to return as JSON):
 *   tldr       one or two sentences
 *   points     3–5 key points
 *   takeaways  up to 3 practical actions
 *   audience   who it is for
 *   sections   what's inside (headings)
 *   minutes    reading time
 *
 * Readers without access get only tldr + sections, so the summary never gives away the locked text.
 * Real build: call the model once when the paper is published, store the JSON, show the same card.
 */
class ArticleSummary
{
    private const SKIP = ['references', 'keywords', 'consent and privacy', 'summary', 'conclusion'];
    private const AUDIENCE = [
        'science' => 'Students, parents and teachers curious about the science behind teen health.',
        'social' => 'Students and parents dealing with friendships, peers and online life.',
        'education' => 'Secondary school students and the parents who support their study.',
        'mental-health' => 'Students and families looking after their wellbeing.',
        'parenting' => 'Parents and carers of school-age children.',
        'career' => 'School leavers planning their next step, and their parents.',
    ];
    private const ACTION = '/^(try|start|ask|use|keep|set|plan|agree|talk|protect|take|avoid|model|break|write|make|limit|check|speak|choose|build|give|let)\b/i';

    public static function make(Submission $a, bool $full): array
    {
        $blocks = ContentRenderer::blocks($a->content);
        $sections = [];   // heading => paragraphs
        $current = null;
        foreach ($blocks as $b) {
            if (ContentRenderer::isHeading($b)) {
                $current = trim(substr($b, 3));
                $sections[$current] = [];
            } else {
                $sections[$current ?? ''][] = $b;
            }
        }
        $headings = array_values(array_filter(array_keys($sections), fn ($h) => $h !== ''));
        $words = str_word_count(strip_tags(($a->abstract ?? '') . ' ' . ($a->content ?? '')));
        $basedOnAbstract = ! $a->content;

        $body = array_values(array_filter($blocks, fn ($b) => ! ContentRenderer::isHeading($b)));
        $summary = [
            'tldr'     => self::firstSentences($a->abstract ?: ContentRenderer::plain(array_slice($body, 0, 1)), 2),
            'sections' => array_map(fn ($h) => preg_replace('/^\d+\.\s*/', '', $h), $headings),
            'minutes'  => max(1, (int) ceil(max($words, $a->file_path ? 1500 : 0) / 200)),
            'audience' => self::audience($a, $sections),
            'points'   => [],
            'takeaways' => [],
            'full'     => $full,
            'abstract_only' => $basedOnAbstract,
        ];
        if (! $full || $basedOnAbstract) {
            return $summary;
        }

        // Key points: an existing "Key points" list wins; otherwise the opening sentence of each section.
        $keyList = self::bullets($sections, 'key points');
        $points = $keyList ?: [];
        if (! $points) {
            foreach ($sections as $heading => $paras) {
                if (self::skip($heading) || ! $paras) {
                    continue;
                }
                $points[] = self::firstSentences(ContentRenderer::plain([$paras[0]]), 1);
            }
        }
        $summary['points'] = array_slice(array_values(array_filter($points)), 0, 5);

        // Takeaways: bullets or sentences that tell the reader what to do.
        $takeaways = [];
        foreach ($body as $block) {
            $text = ContentRenderer::plain([$block]);
            foreach (preg_split('/(?<=[.!?])\s+|\n/', $text) as $sentence) {
                $sentence = trim(preg_replace('/^(Step \d+:\s*|[-*•]\s*)/i', '', $sentence));
                if (preg_match(self::ACTION, $sentence) && ! in_array($sentence, $summary['points'], true)) {
                    $takeaways[] = Str::limit($sentence, 160);
                }
            }
        }
        $summary['takeaways'] = array_slice(array_values(array_unique($takeaways)), 0, 3);

        return $summary;
    }

    private static function audience(Submission $a, array $sections): string
    {
        foreach ($sections as $heading => $paras) {
            if (Str::lower($heading) === 'who this guide is for' && $paras) {
                return self::firstSentences(ContentRenderer::plain([$paras[0]]), 1);
            }
        }

        return __(self::AUDIENCE[$a->category] ?? 'Students, parents and counsellors.');
    }

    private static function bullets(array $sections, string $heading): array
    {
        foreach ($sections as $h => $paras) {
            if (Str::lower($h) === $heading) {
                $items = [];
                foreach ($paras as $p) {
                    foreach (explode("\n", $p) as $line) {
                        if (preg_match('/^\s*[-*•]\s*(.+)$/u', $line, $m)) {
                            $items[] = trim($m[1]);
                        }
                    }
                }

                return $items;
            }
        }

        return [];
    }

    private static function skip(string $heading): bool
    {
        $h = Str::lower(preg_replace('/^\d+\.\s*/', '', $heading));

        return $heading === '' || in_array($h, self::SKIP, true);
    }

    private static function firstSentences(string $text, int $n): string
    {
        $parts = preg_split('/(?<=[.!?])\s+/', trim(preg_replace('/\s+/', ' ', $text)));

        return Str::limit(implode(' ', array_slice($parts, 0, $n)), 280);
    }
}
