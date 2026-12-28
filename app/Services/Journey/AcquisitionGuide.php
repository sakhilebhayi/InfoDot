<?php

namespace App\Services\Journey;

use App\Models\Team;
use App\Support\BusinessTools;

/**
 * The customer acquisition and revenue guide: five parts, each a few practical actions. An action is "done" only when a fact says so (a page
 * published, a first enquiry received); where nothing InfoDot holds can say, it is shown without a tick. No part promises customers or income.
 */
final class AcquisitionGuide
{
    /**
     * @param  array<string, mixed>  $f  BusinessFacts::for()
     * @return list<array{key: string, title: string, intro: string, items: list<array{title: string, detail: string, done: ?bool, url: string, action: string}>}>
     */
    public static function for(Team $team, array $f): array
    {
        $e = $f['enquiries'];
        $edit = route('business.edit', $team);
        $read = fn (string $slug) => route('topics.show', $slug);
        $platform = fn (string $key, string $label) => BusinessTools::shown($key) ? [['title' => 'Dot.'.$label.' can help here', 'detail' => 'Open its page to see what it does and whether it fits. Switching a platform on does not commit you to anything.', 'done' => null, 'url' => route('platforms.show', $key), 'action' => 'See Dot.'.$label]] : [];

        return [
            ['key' => 'understand', 'title' => 'Understand your customers', 'intro' => 'Know who you are for before you spend time or money reaching them.', 'items' => [
                ['title' => 'Say who your customers are', 'detail' => 'Name the industries or kinds of customer you serve on your business page.', 'done' => null, 'url' => $edit, 'action' => 'Edit the business page'],
                ['title' => 'Read about understanding customers', 'detail' => 'Guides from InfoDot and from other businesses on needs, problems and how people decide to buy.', 'done' => null, 'url' => $read('understanding-customers'), 'action' => 'Open the topic'],
            ]],
            ['key' => 'offer', 'title' => 'Shape your offer', 'intro' => 'Make it easy to see what you sell and why it is worth the price.', 'items' => [
                ['title' => 'Describe your products and services', 'detail' => 'People cannot ask for what they cannot see.', 'done' => $f['products'], 'url' => $edit, 'action' => 'Add products and services'],
                ['title' => 'Check your pricing', 'detail' => 'Read how other businesses cover their costs and explain their prices.', 'done' => null, 'url' => $read('pricing-products-and-services'), 'action' => 'Open the topic'],
            ]],
            ['key' => 'find', 'title' => 'Be easy to find', 'intro' => 'Give customers a page to land on and a way to reach you.', 'items' => [
                ['title' => 'Make your business page public', 'detail' => 'A public page is listed in the directory and opens without signing in.', 'done' => $f['public'], 'url' => $edit, 'action' => 'Choose who can see it'],
                ['title' => 'Accept enquiries', 'detail' => 'Switch this on so a visitor can write to you from your page.', 'done' => $f['accepts'], 'url' => $edit, 'action' => 'Allow enquiries'],
                ...(app(FindCustomersFeature::class)->available() ? [['title' => 'Choose a way to find customers', 'detail' => 'Each one has the steps, the words to use and what to change when it is not working.', 'done' => null, 'url' => route('find-customers'), 'action' => 'See the ways']] : []),
                ['title' => 'Read about marketing and sales', 'detail' => 'Practical ways other businesses found their first customers.', 'done' => null, 'url' => $read('marketing-and-sales'), 'action' => 'Open the topic'],
            ]],
            ['key' => 'convert', 'title' => 'Turn interest into sales', 'intro' => 'Answer quickly and follow up.', 'items' => [
                ['title' => 'Receive your first enquiry', 'detail' => $e['total'] > 0 ? 'You have received '.$e['total'].' so far.' : 'None yet. Nothing here is a promise that they will come; a complete public page makes it possible.', 'done' => $e['total'] > 0, 'url' => route('inbox'), 'action' => 'Open the inbox'],
                ['title' => 'Reply to an enquiry', 'detail' => $e['answered'] > 0 ? 'You have replied to '.$e['answered'].'.' : 'Your first reply starts the conversation.', 'done' => $e['answered'] > 0, 'url' => route('inbox'), 'action' => 'Open the inbox'],
                ...$platform('forms', 'Forms'),
            ]],
            ['key' => 'revenue', 'title' => 'See what you earn and spend', 'intro' => 'InfoDot does not see your sales or costs. A platform that holds them can.', 'items' => [
                ['title' => 'Keep track of income and expenses', 'detail' => 'Use a finance tool to record sales and costs so you can see your margin. This guide cannot measure it for you.', 'done' => null, 'url' => $read('financial-management'), 'action' => 'Open the topic'],
                ...$platform('finance', 'Finance'),
                ...$platform('analytics', 'Analytics'),
            ]],
        ];
    }
}
