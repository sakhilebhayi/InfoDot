<?php

namespace Tests\Feature\Processes;

use App\Models\ProcessTemplate;
use App\Support\Departments;
use App\Support\Processes\CustomerMethods;
use App\Support\Processes\ProcessShape;

/**
 * Customer acquisition C1 (owner brief 2026-12-27): the first ways of finding customers. They keep every rule of the library, have the four
 * sections of their own, and never teach a business to write to or phone somebody who has not agreed.
 */
class ProcessTemplateCustomerMethodsTest extends ProcessTemplateBatchTwoTest
{
    protected const BATCH = 'method_';

    protected const STAGES = ['start', 'manage'];

    protected const EXTRA = true;

    protected const SLUGS = [
        'asking-customers-for-introductions',
        'getting-found-on-google-maps',
        'earning-customer-reviews',
        'winning-customers-on-whatsapp',
        'networking-to-find-customers',
        'working-with-referral-partners',
        'visiting-businesses-to-sell',
        'asking-permission-to-send-marketing-messages',
        'phoning-people-who-agreed-to-a-call',
        'winning-customers-on-linkedin',
        'advertising-on-google-search',
        'advertising-on-facebook-and-instagram',
        'selling-at-markets-and-pop-ups',
        'selling-on-an-online-marketplace',
        'subcontracting-for-larger-businesses',
        'getting-on-the-supplier-list-of-a-large-company',
        'selling-more-to-customers-you-have',
        'giving-talks-and-workshops',
        'demonstrating-what-you-sell',
        'exhibiting-at-a-trade-show',
        'joining-an-industry-association',
        'making-short-videos-to-find-customers',
        'advertising-with-flyers-and-local-media',
        'selling-through-resellers-and-agents',
        'winning-back-past-customers',
    ];

    /** The kinds of business the owner chose to begin with (decision D7). */
    private const BUSINESSES = ['/plumber/i', '/graphic designer/i', '/builder/i', '/consultant/i', '/shop/i'];

    public function test_each_way_is_on_the_page_in_a_department_and_in_nobodys_given_list(): void
    {
        $this->load();

        foreach (ProcessTemplate::all() as $t) {
            $this->assertContains($t->slug, CustomerMethods::slugs());
            $this->assertContains(Departments::ofTemplate($t->slug), ['sales', 'marketing'], $t->slug);
            $this->assertNull($t->journey_level, $t->slug.' would be given to every business');
        }
    }

    public function test_the_page_names_only_processes_that_exist_once_each_and_begins_with_its_own(): void
    {
        $known = [];
        foreach ([...(array) glob(database_path('processes/templates_*.php')), ...(array) glob(database_path(CustomerMethods::FILES))] as $path) {
            $known = [...$known, ...array_keys(require $path)];
        }
        $slugs = CustomerMethods::slugs();

        $this->assertSame([], array_values(array_diff($slugs, $known)));
        $this->assertSame($slugs, array_values(array_unique($slugs)));
        foreach (CustomerMethods::all()['starts'] as $start) {
            $this->assertSame([], array_values(array_diff($start['methods'], $slugs)), $start['name']);
        }
        foreach (CustomerMethods::all()['groups'] as $group) {
            foreach ($group['methods'] as $slug => $method) {
                $this->assertArrayHasKey($method['cost'], CustomerMethods::COSTS, $slug);
            }
        }
    }

    public function test_every_way_has_examples_for_five_kinds_of_business_and_says_they_are_made_up(): void
    {
        $this->load();

        foreach (ProcessTemplate::all() as $t) {
            $this->assertStringStartsWith('These are made-up examples.', (string) $t->examples, $t->slug);
            foreach (self::BUSINESSES as $business) {
                $this->assertMatchesRegularExpression($business, (string) $t->examples, $t->slug);
            }
            $this->assertStringContainsString('does not suit', str_replace(['suits less well', 'adds little'], 'does not suit', (string) $t->purpose), $t->slug.' does not say who it is wrong for');
        }
    }

    public function test_the_words_stay_plain_and_promise_nothing(): void
    {
        $this->load();

        foreach (ProcessTemplate::all() as $t) {
            $words = json_encode($t->only([...array_keys(ProcessShape::SECTIONS), 'title', 'summary', 'dot_tools', 'steps']), JSON_UNESCAPED_UNICODE);
            $this->assertDoesNotMatchRegularExpression('/\b(guaranteed?|proven|double your|teams?)\b/i', $words, $t->slug);
            $this->assertDoesNotMatchRegularExpression('/\d+ ?% of (customers|people|businesses|calls|emails)/i', $words, $t->slug.' states a rate');
        }
    }

    public function test_the_ways_that_approach_somebody_first_keep_to_the_law(): void
    {
        $this->load();
        $all = fn (string $slug): string => (string) json_encode(ProcessTemplate::where('slug', $slug)->sole()->toArray(), JSON_UNESCAPED_UNICODE);

        $ask = $all('asking-permission-to-send-marketing-messages');
        foreach (['only once', 'Put no offer in it', 'No answer means no', 'stop list', '31 January 2027', 'Form 4', 'businesses as well as people'] as $rule) {
            $this->assertStringContainsString($rule, $ask);
        }

        $phone = $all('phoning-people-who-agreed-to-a-call');
        foreach (['Leave everybody else out', 'no court has settled it', 'between 08:00 and 20:00', 'between 09:00 and 13:00', 'Do not call on Sundays or public holidays', 'record that agreement electronically', 'five business days'] as $rule) {
            $this->assertStringContainsString($rule, $phone);
        }

        $visit = $all('visiting-businesses-to-sell');
        foreach (['Do the written check', 'least intrusive', 'five business days', 'right to tell you to stop', 'messages need consent'] as $rule) {
            $this->assertStringContainsString($rule, $visit);
        }

        $this->assertStringContainsString('Offers only to people who agreed', (string) json_encode(CustomerMethods::all()));
        $this->assertStringContainsString('Section 38', $all('asking-customers-for-introductions'));
        $this->assertStringContainsString('ask only for good ones', $all('earning-customer-reviews'));
        $this->assertStringContainsString('competitor', $all('networking-to-find-customers'));

        foreach (['asking-permission-to-send-marketing-messages', 'phoning-people-who-agreed-to-a-call', 'winning-customers-on-whatsapp', 'visiting-businesses-to-sell'] as $slug) {
            $this->assertStringContainsString('inforegulator.org.za', (string) ProcessTemplate::where('slug', $slug)->sole()->sources, $slug);
        }
    }

    public function test_the_ways_of_the_second_batch_keep_to_the_law_and_state_no_price_of_another_company(): void
    {
        $this->load();
        $words = fn (string $slug): string => (string) json_encode(ProcessTemplate::where('slug', $slug)->sole()->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach ([
            'winning-customers-on-linkedin' => ['asks for permission first, for a business too', 'No answer means no', 'does not allow it and can limit the account'],
            'advertising-on-google-search' => ['forbids claims that mislead', 'end date'],
            'advertising-on-facebook-and-instagram' => ['Do not upload a list of customers unless each of them agreed', 'permission from people in it', 'forbids misleading claims'],
            'selling-at-markets-and-pop-ups' => ['certificate of acceptability', 'each has its own rules', 'within six months', 'Write down only those who say yes'],
            'selling-on-an-online-marketplace' => ['within seven days of receiving them', 'The law makes exceptions', 'not a blog'],
            'subcontracting-for-larger-businesses' => ['written contract', 'no later than 30 days after your statement', 'letter of good standing'],
            'getting-on-the-supplier-list-of-a-large-company' => ['does not bring an order', 'sworn affidavit each year', 'a false statement is a crime', 'Never pay a person who promises you a place'],
            'selling-more-to-customers-you-have' => ['products like the ones they bought', 'gave them a way to refuse', 'The law limits that'],
        ] as $slug => $rules) {
            foreach ($rules as $rule) {
                $this->assertStringContainsString($rule, $words($slug), $slug);
            }
        }

        // What Google, Meta, LinkedIn or a marketplace charges changes, so no amount in rand is ever stated for it.
        foreach (['winning-customers-on-linkedin', 'advertising-on-google-search', 'advertising-on-facebook-and-instagram', 'selling-on-an-online-marketplace'] as $slug) {
            $this->assertDoesNotMatchRegularExpression('/\bR ?\d/', $words($slug), $slug.' states an amount');
        }
    }

    public function test_the_ways_of_the_third_batch_keep_to_the_law_and_send_offers_only_to_people_who_agreed(): void
    {
        $this->load();
        $words = fn (string $slug): string => str_replace("\\'", "'", (string) json_encode(ProcessTemplate::where('slug', $slug)->sole()->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        foreach ([
            'giving-talks-and-workshops' => ['Coming to a talk is not agreement to receive offers', 'their own written yes', 'music licences'],
            'exhibiting-at-a-trade-show' => ['A visitor who bought nothing is not a customer yet', 'need their written agreement', 'what you pay when you cancel'],
            'making-short-videos-to-find-customers' => ['get the yes in writing', 'ask a parent or guardian', 'often not allowed for a business', 'promotes your own business'],
            'advertising-with-flyers-and-local-media' => ['Phone the municipality before', 'You may not ask more than the price you show', 'say how many'],
            'demonstrating-what-you-sell' => ['must match what you showed', 'within ten business days', 'within five business days', 'does not have to pay'],
            'selling-through-resellers-and-agents' => ['You may not set the lowest price', 'within six months', 'may be an employee in law', 'can be a franchise'],
            'joining-an-industry-association' => ['does not replace a registration the law requires', 'may not agree on prices, divide customers or areas'],
            'winning-back-past-customers' => ['Leave out everybody who said stop', 'they could refuse then and can refuse each time', 'products like the ones they bought', '31 January 2027', 'between 08:00 and 20:00', 'Silence is not a yes'],
        ] as $slug => $rules) {
            foreach ($rules as $rule) {
                $this->assertStringContainsString($rule, $words($slug), $slug);
            }
        }

        // Fees and commissions differ and InfoDot has no figures, so none is ever stated. R60 is the price in a script, not a fee.
        foreach (['exhibiting-at-a-trade-show', 'joining-an-industry-association', 'advertising-with-flyers-and-local-media', 'giving-talks-and-workshops'] as $slug) {
            $this->assertDoesNotMatchRegularExpression('/\bR ?\d/', $words($slug), $slug.' states an amount');
        }
        $this->assertDoesNotMatchRegularExpression('/\d+ ?%/', $words('selling-through-resellers-and-agents'));
    }
}
