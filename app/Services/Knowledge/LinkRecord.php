<?php

namespace App\Services\Knowledge;

use App\Models\ContentLink;
use App\Models\ProcessTemplate;
use App\Models\Questions;
use App\Support\Knowledge\LinkedContent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Business navigation N2: keeps the record of links (content_links) equal to what the library states, and reads it.
 *
 * What the library states comes from three places: database/processes/links.php (process to process, decided by reading), the guides a
 * process names, and the processes, guides, platforms and related questions a library question names. A moderator's own rows, and links a
 * moderator took away, are never touched. The record may name content that is not published: whoever reads it shows only what is.
 */
class LinkRecord
{
    /** @return array<string, int> how many links the files state, by relation */
    public function rebuild(): array
    {
        $rows = [...$this->processLinks((array) require database_path('processes/links.php')), ...$this->guideLinks(), ...$this->questionLinks()];
        $now = now();

        DB::transaction(function () use ($rows, $now): void {
            ContentLink::query()->where('basis', 'file')->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                ContentLink::query()->insertOrIgnore(array_map(fn (array $row): array => [...$row, 'basis' => 'file', 'created_at' => $now, 'updated_at' => $now], $chunk));
            }
        });

        return array_count_values(array_column($rows, 'relation'));
    }

    /**
     * The published processes a process links to, in the order stated, each with its link as the relation "link".
     *
     * @return Collection<int, ProcessTemplate>
     */
    public function processes(string $slug, string $relation): Collection
    {
        $links = ContentLink::query()->stands()->where(['from_type' => ContentLink::PROCESS, 'from_key' => $slug, 'relation' => $relation, 'to_type' => ContentLink::PROCESS])
            ->orderBy('position')->orderBy('id')->get();
        $templates = $links->isEmpty() ? collect() : ProcessTemplate::published()->whereIn('slug', $links->pluck('to_key'))->get()->keyBy('slug');

        return $links->filter(fn (ContentLink $link): bool => $templates->has($link->to_key))
            ->map(fn (ContentLink $link): ProcessTemplate => $templates[$link->to_key]->setRelation('link', $link))->values()->toBase();
    }

    /**
     * @param  array<string, array<string, array<int|string, mixed>>>  $file
     * @return list<array<string, mixed>>
     */
    private function processLinks(array $file): array
    {
        $rows = [];
        foreach ($file as $slug => $relations) {
            foreach ([ContentLink::BEFORE, ContentLink::NEXT, ContentLink::INSTEAD_OF] as $relation) {
                $position = 0;
                foreach ($relations[$relation] ?? [] as $to => $link) {
                    $rows[] = $this->row(ContentLink::PROCESS, $slug, $relation, ContentLink::PROCESS, (string) $to, $position++, [
                        'requirement' => $link['requirement'] ?? ContentLink::PRACTICE, 'why' => $link['why'], 'source_url' => $link['source'] ?? null,
                    ]);
                }
            }
            foreach (array_values($relations[ContentLink::USES] ?? []) as $position => $to) {
                $rows[] = $this->row(ContentLink::PROCESS, $slug, ContentLink::USES, ContentLink::PROCESS, (string) $to, $position);
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function guideLinks(): array
    {
        $rows = [];
        foreach (ProcessTemplate::query()->whereNotNull('based_on')->orderBy('id')->get(['id', 'slug', 'based_on']) as $template) {
            foreach (LinkedContent::guideKeys($template) as $position => $guide) {
                $rows[] = $this->row(ContentLink::GUIDE, $guide, ContentLink::SUPPORTS, ContentLink::PROCESS, $template->slug, $position);
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function questionLinks(): array
    {
        $rows = [];
        $questions = Questions::query()->withoutGlobalScopes()->whereNotNull('seed_key')->whereNotNull('library')->select(['id', 'seed_key', 'library']);

        foreach ($questions->lazyById(300) as $question) {
            $key = (string) $question->getAttribute('seed_key');
            $library = (array) $question->library;
            $named = [
                [ContentLink::ANSWERS, ContentLink::PROCESS, $library['processes'] ?? []],
                [ContentLink::ANSWERS, ContentLink::GUIDE, $library['solutions'] ?? []],
                [ContentLink::USES, ContentLink::PLATFORM, LinkedContent::platformKeys((array) ($library['platforms'] ?? []))],
                [ContentLink::RELATED, ContentLink::QUESTION, $library['related'] ?? []],
            ];
            foreach ($named as [$relation, $type, $keys]) {
                foreach (array_values((array) $keys) as $position => $to) {
                    $rows[] = $this->row(ContentLink::QUESTION, $key, $relation, $type, (string) $to, $position);
                }
            }
        }

        return $rows;
    }

    /**
     * @param  array<string, string|null>  $details
     * @return array<string, mixed>
     */
    private function row(string $fromType, string $from, string $relation, string $toType, string $to, int $position, array $details = []): array
    {
        return ['from_type' => $fromType, 'from_key' => $from, 'relation' => $relation, 'to_type' => $toType, 'to_key' => $to, 'position' => $position,
            'requirement' => ContentLink::PRACTICE, 'why' => null, 'source_url' => null, ...$details];
    }
}
