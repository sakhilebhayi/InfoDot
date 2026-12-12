<?php

namespace Tests\Feature\Onboarding;

use App\Services\Onboarding\WebsiteExtractor;
use App\Services\Web\FetchFailed;
use App\Services\Web\SafeFetcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Refactoring Phase 4g: pins the current output of WebsiteExtractor's structured data reading (fromOrganization) and its page signals
 * (Open Graph, meta description, title, mailto, tel and social links), so a refactor of those private methods cannot change any field,
 * confidence or "from" label. Each page is a single home page on pin.example.co.za with no subpages and no robots rules.
 */
class WebsiteExtractorPinTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SafeFetcher::$resolver = fn (string $host) => ['203.0.114.10'];
        Cache::flush();
    }

    protected function tearDown(): void
    {
        SafeFetcher::$resolver = null;
        parent::tearDown();
    }

    /**
     * Reads one home page and returns the extracted fields.
     *
     * @return array<string, array{value: mixed, confidence: float, from: string}>
     */
    private function fieldsFor(string $body, string $contentType = 'text/html; charset=utf-8', string $host = 'pin.example.co.za'): array
    {
        // Fakes stack within one test, so a second page in the same test needs its own host.
        Http::fake([
            $host.'/robots.txt' => Http::response('', 404),
            $host.'/*' => Http::response($body, 200, ['Content-Type' => $contentType]),
        ]);

        return app(WebsiteExtractor::class)->extract($host)['fields'];
    }

    /** A page whose head carries one JSON-LD block for the given object. */
    private function pageWithJsonLd(array $data, string $extraHead = '', string $body = ''): string
    {
        return '<!doctype html><html><head>'.$extraHead.'<script type="application/ld+json">'.json_encode($data).'</script></head><body>'.$body.'</body></html>';
    }

    private const WEBSITE = ['value' => 'https://pin.example.co.za', 'confidence' => 1.0, 'from' => 'the address you gave'];

    public function test_each_organization_field_comes_with_its_structured_data_confidence(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => '  Acme   Holdings ',
            'description' => 'We make <b>anvils</b> &amp; rockets.',
            'email' => 'MAILTO:Hello@Acme.co.za',
            'telephone' => '+27 (31) 555-0100 ext',
        ]));

        $this->assertSame([
            'name' => ['value' => 'Acme Holdings', 'confidence' => 0.9, 'from' => 'structured data'],
            'description' => ['value' => 'We make anvils & rockets.', 'confidence' => 0.85, 'from' => 'structured data'],
            'contact_email' => ['value' => 'hello@acme.co.za', 'confidence' => 0.85, 'from' => 'structured data'],
            'contact_phone' => ['value' => '+27 (31) 555-0100 ', 'confidence' => 0.85, 'from' => 'structured data'],
            'website' => self::WEBSITE,
        ], $fields);
    }

    public function test_a_full_address_object_is_joined_in_order_with_a_plain_country(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'LocalBusiness',
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => '12 Dock Road', 'addressLocality' => 'Durban', 'addressRegion' => 'KZN', 'postalCode' => '4001', 'addressCountry' => 'ZA'],
        ]));

        $this->assertSame(['value' => '12 Dock Road, Durban, KZN, 4001, ZA', 'confidence' => 0.8, 'from' => 'structured data'], $fields['location']);
    }

    public function test_an_address_country_given_as_an_object_uses_its_name(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'address' => ['addressLocality' => 'Cape Town', 'addressCountry' => ['@type' => 'Country', 'name' => 'South Africa']],
        ]));

        $this->assertSame(['value' => 'Cape Town, South Africa', 'confidence' => 0.8, 'from' => 'structured data'], $fields['location']);
    }

    public function test_blank_and_non_string_address_parts_are_left_out_and_inner_spaces_are_collapsed(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'address' => ['streetAddress' => '   ', 'addressLocality' => ' Durban ', 'addressRegion' => '', 'postalCode' => 4001, 'addressCountry' => ['@type' => 'Country']],
        ]));

        // The numeric postal code is dropped (only strings count) and the part's own spaces stay around the comma.
        $this->assertSame(['value' => 'Durban', 'confidence' => 0.8, 'from' => 'structured data'], $fields['location']);

        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'address' => ['streetAddress' => '1 Main  Road ', 'addressLocality' => 'Durban'],
        ]), host: 'pin2.example.co.za');
        $this->assertSame('1 Main Road , Durban', $fields['location']['value']);
    }

    public function test_an_address_object_with_no_usable_parts_gives_no_location(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'name' => 'Acme',
            'address' => ['streetAddress' => ' ', 'addressCountry' => ['@type' => 'Country']],
        ]));

        $this->assertArrayNotHasKey('location', $fields);
    }

    public function test_an_address_given_as_a_string_has_confidence_point_seven(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'address' => "  5 Long Street,\n  Cape Town  ",
        ]));

        $this->assertSame(['value' => '5 Long Street, Cape Town', 'confidence' => 0.7, 'from' => 'structured data'], $fields['location']);

        $fields = $this->fieldsFor($this->pageWithJsonLd(['@type' => 'Organization', 'name' => 'Acme', 'address' => '   ']), host: 'pin2.example.co.za');
        $this->assertArrayNotHasKey('location', $fields);
    }

    public function test_an_invalid_email_and_an_invalid_phone_in_structured_data_are_dropped(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'name' => 'Acme',
            'email' => 'mailto:not-an-email',
            'telephone' => '12345',
        ]));

        $this->assertSame(['name', 'website'], array_keys($fields));

        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'name' => 'Acme',
            'email' => ['hello@acme.co.za'],
            'telephone' => '+27 31 555 0100 1234 5678',
        ]), host: 'pin2.example.co.za');
        $this->assertSame(['name', 'website'], array_keys($fields), 'a non-string email and a phone of more than 15 digits are dropped');
    }

    public function test_same_as_keeps_social_profiles_and_skips_non_strings_share_buttons_and_other_sites(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd([
            '@type' => 'Organization',
            'sameAs' => [
                ['url' => 'https://www.instagram.com/acme'],
                42,
                'https://www.facebook.com/sharer/sharer.php?u=https://acme.co.za',
                'https://twitter.com/intent/tweet?text=hi',
                'http://www.linkedin.com/company/acme-insecure',
                'https://example.org/acme',
                'https://www.linkedin.com/company/acme/',
                'https://www.youtube.com/@acme',
            ],
        ]));

        $this->assertSame([
            'value' => ['linkedin' => 'https://www.linkedin.com/company/acme/', 'youtube' => 'https://www.youtube.com/@acme'],
            'confidence' => 0.85,
            'from' => 'social profile links',
        ], $fields['links']);
    }

    public function test_same_as_as_a_single_string_is_read(): void
    {
        $fields = $this->fieldsFor($this->pageWithJsonLd(['@type' => 'Organization', 'sameAs' => 'https://www.tiktok.com/@acme']));

        $this->assertSame(['value' => ['tiktok' => 'https://www.tiktok.com/@acme'], 'confidence' => 0.85, 'from' => 'social profile links'], $fields['links']);
    }

    public function test_open_graph_site_name_and_description_and_meta_description(): void
    {
        $fields = $this->fieldsFor('<html><head>'
            .'<meta property="OG:Site_Name" content="  Acme &amp; Sons ">'
            .'<meta property="og:description" content="OG words.">'
            .'<meta name="Description" content="Meta words.">'
            .'</head><body></body></html>');

        $this->assertSame([
            'name' => ['value' => 'Acme & Sons', 'confidence' => 0.6, 'from' => 'Open Graph site name'],
            'description' => ['value' => 'OG words.', 'confidence' => 0.55, 'from' => 'Open Graph description'],
            'website' => self::WEBSITE,
        ], $fields);
    }

    public function test_the_meta_description_is_used_when_there_is_no_open_graph_description(): void
    {
        $fields = $this->fieldsFor('<html><head><meta name="description" content="Meta words."><meta property="og:description" content="   "></head></html>');

        $this->assertSame(['value' => 'Meta words.', 'confidence' => 0.5, 'from' => 'page description'], $fields['description']);
    }

    public function test_the_page_title_is_cut_at_the_first_separator_of_each_kind(): void
    {
        $cases = [
            'Acme | Home' => 'Acme',
            "Acme \u{2013} Home" => 'Acme',
            "Acme \u{2014} Home" => 'Acme',
            'Acme - Home - More' => 'Acme',
            'Acme-Corp | Home' => 'Acme-Corp',
            'Acme|Home' => 'Acme|Home',
            'Plain Acme' => 'Plain Acme',
            '  Acme   Group  ' => 'Acme Group',
        ];

        $n = 0;
        foreach ($cases as $title => $expected) {
            $fields = $this->fieldsFor('<html><head><title>'.$title.'</title></head></html>', host: 'title'.(++$n).'.example.co.za');
            $this->assertSame(['value' => $expected, 'confidence' => 0.3, 'from' => 'page title'], $fields['name'], $title);
        }
    }

    public function test_a_mailto_link_loses_its_query_and_is_lowercased_and_a_bad_one_is_dropped(): void
    {
        $fields = $this->fieldsFor('<html><body>'
            .'<a href="mailto:not valid">Bad</a>'
            .'<a href=" MAILTO: Sales@Acme.co.za ?subject=Hello&body=Hi">Mail</a>'
            .'<a href="mailto:second@acme.co.za">Second</a>'
            .'</body></html>');

        $this->assertSame(['value' => 'sales@acme.co.za', 'confidence' => 0.7, 'from' => 'a mailto link'], $fields['contact_email']);
    }

    public function test_a_tel_link_is_url_decoded_and_a_short_one_is_dropped(): void
    {
        $fields = $this->fieldsFor('<html><body>'
            .'<a href="tel:123">Short</a>'
            .'<a href="TEL:+27%2031%20555%200100">Call</a>'
            .'</body></html>');

        $this->assertSame(['value' => '+27 31 555 0100', 'confidence' => 0.7, 'from' => 'a tel link'], $fields['contact_phone']);
    }

    public function test_social_profile_links_on_the_page_are_collected_per_slot(): void
    {
        $fields = $this->fieldsFor('<html><body>'
            .'<a href="https://m.facebook.com/acme/">FB</a>'
            .'<a href="https://www.facebook.com/sharer.php?u=x">Share</a>'
            .'<a href="https://x.com/acme">X</a>'
            .'<a href="https://twitter.com/other">Twitter</a>'
            .'<a href="https://www.linkedin.com/">Bare host</a>'
            .'</body></html>');

        $this->assertSame([
            'value' => ['facebook' => 'https://www.facebook.com/acme', 'x' => 'https://x.com/acme'],
            'confidence' => 0.7,
            'from' => 'social profile links',
        ], $fields['links']);
    }

    public function test_structured_data_beats_meta_title_and_links_and_ties_keep_the_first_candidate(): void
    {
        $page = '<html><head><title>Title Name | Home</title>'
            .'<meta property="og:site_name" content="OG Name">'
            .'<meta property="og:description" content="OG words.">'
            .'<script type="application/ld+json">'.json_encode(['@graph' => [
                ['@type' => 'Organization', 'name' => 'First Org', 'description' => 'Org words.', 'email' => 'org@acme.co.za', 'telephone' => '031 555 0100', 'sameAs' => ['https://www.instagram.com/acme.org']],
                ['@type' => 'Organization', 'name' => 'Second Org', 'address' => '1 Road'],
            ]]).'</script>'
            .'<script type="application/ld+json">'.json_encode(['@type' => 'Store', 'address' => '2 Road']).'</script>'
            .'</head><body><a href="mailto:page@acme.co.za">Mail</a><a href="mailto:other@acme.co.za">Mail</a><a href="tel:0315550199">Call</a>'
            .'<a href="https://www.instagram.com/acme.page">IG</a><a href="https://www.linkedin.com/company/acme">LI</a></body></html>';

        $fields = $this->fieldsFor($page);

        $this->assertSame([
            'name' => ['value' => 'First Org', 'confidence' => 0.9, 'from' => 'structured data'],
            'description' => ['value' => 'Org words.', 'confidence' => 0.85, 'from' => 'structured data'],
            'contact_email' => ['value' => 'org@acme.co.za', 'confidence' => 0.85, 'from' => 'structured data'],
            'contact_phone' => ['value' => '031 555 0100', 'confidence' => 0.85, 'from' => 'structured data'],
            'location' => ['value' => '1 Road', 'confidence' => 0.7, 'from' => 'structured data'],
            'website' => self::WEBSITE,
            'links' => [
                'value' => ['instagram' => 'https://www.instagram.com/acme.org/', 'linkedin' => 'https://www.linkedin.com/company/acme/'],
                // round((0.85 + 0.7) / 2, 2) gives 0.77, not 0.78, because of float representation.
                'confidence' => 0.77,
                'from' => 'social profile links',
            ],
        ], $fields);
    }

    public function test_a_lower_meta_signal_never_replaces_a_higher_one_and_equal_meta_signals_keep_the_first(): void
    {
        $fields = $this->fieldsFor('<html><head><title>Title Name</title><meta property="og:site_name" content="OG Name"></head>'
            .'<body><a href="mailto:first@acme.co.za">1</a><a href="mailto:second@acme.co.za">2</a></body></html>');

        $this->assertSame(['value' => 'OG Name', 'confidence' => 0.6, 'from' => 'Open Graph site name'], $fields['name']);
        $this->assertSame('first@acme.co.za', $fields['contact_email']['value']);
    }

    public function test_a_page_that_is_not_html_is_refused(): void
    {
        $this->expectException(FetchFailed::class);
        $this->expectExceptionMessage('That address is not a web page.');

        $this->fieldsFor('{"name":"Acme"}', 'application/json');
    }

    public function test_an_empty_page_gives_only_the_website(): void
    {
        $this->assertSame(['website' => self::WEBSITE], $this->fieldsFor(''));
        $this->assertSame(['value' => 'https://pin2.example.co.za', 'confidence' => 1.0, 'from' => 'the address you gave'], $this->fieldsFor("   \n  ", host: 'pin2.example.co.za')['website']);
        $this->assertCount(1, $this->fieldsFor("   \n  ", host: 'pin3.example.co.za'));
    }

    public function test_json_ld_that_is_not_an_organization_or_not_valid_gives_nothing(): void
    {
        $page = '<html><head>'
            .'<script type="application/ld+json">{not json</script>'
            .'<script type="application/ld+json">'.json_encode(['@type' => 'WebSite', 'name' => 'Site name']).'</script>'
            .'<script type="application/ld+json">'.json_encode(['@type' => 'Person', 'name' => 'A person']).'</script>'
            .'</head></html>';

        $this->assertSame(['website' => self::WEBSITE], $this->fieldsFor($page));
    }
}
