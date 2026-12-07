<?php

namespace Tests\Unit\Capture;

use App\Support\Capture\WebAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Data capture: a website typed with or without its scheme is read into one standard address, or the person is asked. */
class WebAddressTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function read(): array
    {
        return [
            'bare domain' => ['mybusiness.co.za', 'https://mybusiness.co.za', 'mybusiness.co.za'],
            'www domain' => ['www.mybusiness.co.za', 'https://www.mybusiness.co.za', 'mybusiness.co.za'],
            'full address' => ['https://mybusiness.co.za', 'https://mybusiness.co.za', 'mybusiness.co.za'],
            'closing slash' => ['https://mybusiness.co.za/', 'https://mybusiness.co.za', 'mybusiness.co.za'],
            'capitals in the host' => ['MyBusiness.CO.ZA/Shop', 'https://mybusiness.co.za/Shop', 'mybusiness.co.za/Shop'],
            'http is kept as typed' => ['http://mybusiness.co.za', 'http://mybusiness.co.za', 'mybusiness.co.za'],
            'tracking is dropped' => ['mybusiness.co.za/shop?utm_source=fb&page=2&fbclid=xyz', 'https://mybusiness.co.za/shop?page=2', 'mybusiness.co.za/shop?page=2'],
            'surrounding space' => ['  mybusiness.co.za  ', 'https://mybusiness.co.za', 'mybusiness.co.za'],
        ];
    }

    #[DataProvider('read')]
    public function test_what_people_type_is_read_into_one_address(string $typed, string $stored, string $shown): void
    {
        $result = WebAddress::resolve($typed);

        $this->assertTrue($result->ok(), (string) $result->message);
        $this->assertSame($stored, $result->value);
        $this->assertSame($shown, $result->shown);
    }

    /** @return array<string, array{string, string}> */
    public static function asked(): array
    {
        return [
            'words' => ['my business website', 'no spaces'],
            'an email address' => ['info@mybusiness.co.za', 'looks like an email address'],
            'no ending' => ['mybusiness', 'not complete'],
            'another scheme' => ['ftp://mybusiness.co.za', 'Type the website address'],
            'a script' => ['javascript://mybusiness.co.za', 'Type the website address'],
            'a password in the address' => ['https://user:secret@mybusiness.co.za', 'Type the website address'],
            'a number address' => ['192.168.1.10', 'not complete'],
            'this computer' => ['http://localhost', 'not complete'],
        ];
    }

    #[DataProvider('asked')]
    public function test_what_is_not_an_address_is_asked_about(string $typed, string $says): void
    {
        $result = WebAddress::resolve($typed);

        $this->assertFalse($result->ok());
        $this->assertNull($result->value);
        $this->assertStringContainsString($says, (string) $result->message);
    }

    public function test_nothing_typed_and_a_list_instead_of_text_are_both_nothing(): void
    {
        $this->assertTrue(WebAddress::resolve('')->isEmpty());
        $this->assertTrue(WebAddress::resolve(['a', 'b'])->isEmpty());
        $this->assertTrue(WebAddress::resolve(null)->ok());
    }
}
