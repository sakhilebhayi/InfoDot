<?php

namespace Tests\Support;

/** The sites a duty in law may be taken from: government, regulators and the bodies the law names. */
final class OfficialSources
{
    private const HOSTS = ['gov.za', 'cipc.co.za', 'inforegulator.org.za', 'ccma.org.za', 'nhbrc.org.za', 'sacpcmp.org.za'];

    public static function has(?string $url): bool
    {
        $host = (string) parse_url((string) $url, PHP_URL_HOST);

        return array_any(self::HOSTS, fn (string $official): bool => $host === $official || str_ends_with($host, '.'.$official));
    }
}
