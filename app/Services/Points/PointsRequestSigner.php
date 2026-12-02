<?php

namespace App\Services\Points;

use Illuminate\Support\Str;
use Psr\Http\Message\RequestInterface;

/**
 * Signs a request to the Dot Points service (Dot.Dopemine) with signature version 2: the HMAC covers the method,
 * the path, the sorted query, a hash of the body and a single-use nonce, so a signature is good for exactly one
 * request (Dot.Dopemine docs/points-request-signing.md). It runs as a Guzzle request middleware, on the request as
 * it will be sent, so what is signed and what is sent cannot drift apart.
 */
class PointsRequestSigner
{
    public static function sign(RequestInterface $request, string $secret, ?int $timestamp = null, ?string $nonce = null): RequestInterface
    {
        $timestamp = (string) ($timestamp ?? time());
        $nonce ??= Str::random(32);

        $stream = $request->getBody();
        $body = (string) $stream;
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        parse_str($request->getUri()->getQuery(), $query);

        $canonical = self::canonical($timestamp, $nonce, $request->getMethod(), $request->getUri()->getPath() ?: '/', $query, $body);

        return $request
            ->withHeader('X-InfoDot-Signature-Version', '2')
            ->withHeader('X-InfoDot-Timestamp', $timestamp)
            ->withHeader('X-InfoDot-Nonce', $nonce)
            ->withHeader('X-InfoDot-Signature', 'sha256='.hash_hmac('sha256', $canonical, $secret));
    }

    /** @param  array<array-key, mixed>  $query */
    public static function canonical(string $timestamp, string $nonce, string $method, string $path, array $query, string $body): string
    {
        return implode("\n", ['v2', $timestamp, $nonce, strtoupper($method), $path, self::canonicalQuery($query), hash('sha256', $body)]);
    }

    /** @param  array<array-key, mixed>  $query */
    public static function canonicalQuery(array $query): string
    {
        $sort = function (array &$value) use (&$sort): void {
            ksort($value, SORT_STRING);
            foreach ($value as &$child) {
                if (is_array($child)) {
                    $sort($child);
                }
            }
        };
        $sort($query);

        return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
