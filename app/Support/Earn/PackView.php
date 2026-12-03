<?php

namespace App\Support\Earn;

use App\Models\BusinessPack;

/**
 * Turns a pack's plain-text sections into the pieces the page lays out: numbered steps with their "You are done when" check,
 * labelled lines, the quoted message to send, worked examples, week-by-week plans and linked sources. The stored words do
 * not change; this only decides how they are cut up for reading.
 */
class PackView
{
    public function __construct(private readonly BusinessPack $pack) {}

    /**
     * @return list<array{n: int, title: string, sentences: list<string>, done: string}>
     */
    public function steps(): array
    {
        $out = [];
        foreach ($this->pack->lines('steps') as $i => $line) {
            $line = (string) preg_replace('/^Step\s+\d+\s*:\s*/i', '', $line);
            [$title, $body] = array_pad(explode(':', $line, 2), 2, '');
            if (trim($body) === '') {
                $body = $title;
                $title = 'Step '.($i + 1);
            }
            $done = '';
            if (preg_match('/\s*You are done when\s+(.+)$/is', $body, $m)) {
                $done = rtrim(trim($m[1]), '.').'.';
                $body = trim((string) preg_replace('/\s*You are done when\s+.+$/is', '', $body));
            }
            $out[] = ['n' => $i + 1, 'title' => trim($title), 'sentences' => $this->sentences($body), 'done' => $done];
        }

        return $out;
    }

    /**
     * Lines of a section as label and text: "Find them: parents..." gives label "Find them". A line with no short label
     * keeps a null label.
     *
     * @return list<array{label: ?string, text: string}>
     */
    public function labelled(string $section): array
    {
        return array_map(function (string $line): array {
            if (preg_match('/^([^:.\'"“”]{2,42}):\s+(.+)$/s', $line, $m) && ! preg_match('/^https?$/i', $m[1])) {
                return ['label' => trim($m[1]), 'text' => trim($m[2])];
            }

            return ['label' => null, 'text' => $line];
        }, $this->pack->lines($section));
    }

    /** The message to send, taken from the first quoted passage of the first-customer section. */
    public function script(): ?string
    {
        $text = (string) $this->pack->first_customer;
        if (preg_match('/[\'"“‘](.{20,}?)[\'"”’](?=\s*(?:\n|$))/su', $text, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /** @return list<array{label: ?string, text: string}> first-customer lines other than the quoted script */
    public function firstCustomerRest(): array
    {
        $script = $this->script();

        return array_values(array_filter($this->labelled('first_customer'), fn (array $l) => $script === null || ! str_contains($l['text'], $script)));
    }

    /**
     * The price note split into the method, the worked example and the rest.
     *
     * @return array{example: list<string>, rest: list<string>}
     */
    public function price(): array
    {
        $example = [];
        $rest = [];
        foreach ($this->pack->lines('price_note') as $line) {
            if (preg_match('/^(.*?)\s*(Example only.*|Fee example:.*)$/is', $line, $m)) {
                if (trim($m[1]) !== '') {
                    $rest[] = trim($m[1]);
                }
                $example[] = trim($m[2]);
            } else {
                $rest[] = $line;
            }
        }

        return ['example' => $example, 'rest' => $rest];
    }

    /**
     * The first R1 000 plan: the arithmetic headline, the week lines and any closing note.
     *
     * @return array{headline: list<string>, weeks: list<array{label: string, text: string}>, notes: list<string>}
     */
    public function plan(): array
    {
        $headline = [];
        $weeks = [];
        $notes = [];
        foreach ($this->pack->lines('first_1000') as $line) {
            if (preg_match('/^(Weeks?\s+\d+(?:\s*(?:to|and)\s*\d+)?|Month\s+\d+|Day\s+\d+(?:\s*to\s*\d+)?)\s*:\s*(.+)$/i', $line, $m)) {
                $weeks[] = ['label' => $m[1], 'text' => $m[2]];
            } elseif ($weeks === []) {
                $headline[] = $line;
            } else {
                $notes[] = $line;
            }
        }

        return ['headline' => $headline, 'weeks' => $weeks, 'notes' => $notes];
    }

    /**
     * @return list<array{title: string, publisher: string, url: ?string, date: string}>
     */
    public function sources(): array
    {
        $out = [];
        foreach ($this->pack->lines('sources') as $line) {
            if (str_starts_with($line, 'Last reviewed')) {
                continue;
            }
            $url = null;
            if (preg_match('~https?://[^\s]+~', $line, $m)) {
                $url = rtrim($m[0], '.:,;');
            }
            $head = $url !== null ? trim((string) strstr($line, $url, true)) : $line;
            $tail = $url !== null ? trim(substr((string) strstr($line, $url), strlen($url)), ' :') : '';
            $parts = array_map('trim', explode(':', rtrim($head, ': ')));
            $out[] = ['title' => $parts[0] ?? $line, 'publisher' => $parts[1] ?? '', 'url' => $url, 'date' => $tail];
        }

        return $out;
    }

    /** One sentence per entry, so a reader meets one idea at a time. */
    private function sentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?])\s+(?=[A-Z0-9"\'“])/u', trim($text)) ?: [];

        return array_values(array_filter(array_map('trim', $parts)));
    }
}
