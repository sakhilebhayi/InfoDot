<?php

namespace Tests\Unit\Capture;

use App\Support\Capture\WebAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Refactoring Phase 4f: pins what WebAddress::resolve gives today for the edges the first tests do not reach, so the
 * method can be split into smaller steps without any address being read differently.
 */
class WebAddressPinTest extends TestCase
{
    /** @return array<string, array{string, string, string, string}> typed, kept as typed, stored, shown */
    public static function read(): array
    {
        return [
            'a port is kept' => ['a.co.za:8080/x', 'a.co.za:8080/x', 'https://a.co.za:8080/x', 'a.co.za:8080/x'],
            'a lone slash stays when a query follows' => ['a.co.za/?page=2', 'a.co.za/?page=2', 'https://a.co.za/?page=2', 'a.co.za/?page=2'],
            'a lone slash goes when only tracking followed' => ['a.co.za/?utm_source=x', 'a.co.za/?utm_source=x', 'https://a.co.za', 'a.co.za'],
            'leading slashes are dropped' => ['//a.co.za', '//a.co.za', 'https://a.co.za', 'a.co.za'],
            'a name in another script becomes its ascii form' => ['bücher.de', 'bücher.de', 'https://xn--bcher-kva.de', 'xn--bcher-kva.de'],
            'non-breaking space around is trimmed' => ["\u{00A0}a.co.za\u{00A0}", 'a.co.za', 'https://a.co.za', 'a.co.za'],
            'a capital scheme is lowered' => ['HTTPS://A.CO.ZA', 'HTTPS://A.CO.ZA', 'https://a.co.za', 'a.co.za'],
            'the part after # is dropped' => ['a.co.za/p#top', 'a.co.za/p#top', 'https://a.co.za/p', 'a.co.za/p'],
            'empty pairs and tracking leave the rest in order' => ['a.co.za?x=1&&utm_medium=y&y=2', 'a.co.za?x=1&&utm_medium=y&y=2', 'https://a.co.za?x=1&y=2', 'a.co.za?x=1&y=2'],
        ];
    }

    #[DataProvider('read')]
    public function test_the_edges_are_read_as_today(string $typed, string $kept, string $stored, string $shown): void
    {
        $result = WebAddress::resolve($typed);

        $this->assertNull($result->message);
        $this->assertSame($kept, $result->typed);
        $this->assertSame($stored, $result->value);
        $this->assertSame($shown, $result->shown);
    }

    /** @return array<string, array{string, string, string}> typed, kept as typed, the exact question */
    public static function asked(): array
    {
        $address = 'Type the website address, for example mybusiness.co.za';
        $incomplete = 'That address is not complete. It needs an ending such as .co.za or .com';

        return [
            'an email with a path is read as a sign-in, not an email' => ['a@b.co.za/x', 'a@b.co.za/x', $address],
            'an invisible space inside is a space' => ["a\u{200B}b.co.za", 'a b.co.za', 'A web address has no spaces. Type it like this: mybusiness.co.za'],
            'no host at all' => ['https:///x', 'https:///x', $address],
            'a closing dot' => ['a.co.za.', 'a.co.za.', $incomplete],
            'a leading hyphen' => ['-a.co.za', '-a.co.za', $incomplete],
            'an email exactly' => ['info@a.co.za', 'info@a.co.za', 'That looks like an email address. Type the website here, for example mybusiness.co.za'],
        ];
    }

    #[DataProvider('asked')]
    public function test_the_questions_are_word_for_word_as_today(string $typed, string $kept, string $says): void
    {
        $result = WebAddress::resolve($typed);

        $this->assertSame($kept, $result->typed);
        $this->assertNull($result->value);
        $this->assertNull($result->shown);
        $this->assertSame($says, $result->message);
    }
}
