<?php

namespace App\Support\Knowledge;

/**
 * The schema.org markup search engines read on the public topic pages and the public question pages: where a page
 * sits (BreadcrumbList) and what a topic page lists (CollectionPage with an ItemList). Built as data and encoded once,
 * so a title can never break out of the script element.
 */
final class TopicMarkup
{
    private const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

    /**
     * @param  list<array{0: string, 1: string}>  $trail  [name, address] from the home page down to this page
     */
    public static function breadcrumbs(array $trail): string
    {
        return (string) json_encode(self::breadcrumbData($trail), self::FLAGS);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $items  [name, address] of what the page lists, in order
     * @param  list<array{0: string, 1: string}>  $trail
     */
    public static function collection(string $name, string $description, string $url, array $items, array $trail, int $offset = 0): string
    {
        return (string) json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $name,
            'description' => $description,
            'url' => $url,
            'inLanguage' => 'en-ZA',
            'isPartOf' => ['@type' => 'WebSite', 'name' => 'InfoDot', 'url' => url('/')],
            'breadcrumb' => self::breadcrumbData($trail),
            'mainEntity' => [
                '@type' => 'ItemList',
                'itemListElement' => array_map(fn (array $item, int $i) => [
                    '@type' => 'ListItem', 'position' => $offset + $i + 1, 'name' => $item[0], 'url' => $item[1],
                ], $items, array_keys($items)),
            ],
        ], self::FLAGS);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $trail
     * @return array<string, mixed>
     */
    private static function breadcrumbData(array $trail): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn (array $step, int $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $step[0], 'item' => $step[1],
            ], $trail, array_keys($trail)),
        ];
    }
}
