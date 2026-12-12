<?php

namespace App\Services\Connect;

use Carbon\FactoryImmutable;
use DateInterval;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Token\Plain;
use Lcobucci\JWT\Validation\Constraint\IssuedBy;
use Lcobucci\JWT\Validation\Constraint\PermittedFor;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Lcobucci\JWT\Validation\Constraint\StrictValidAt;
use Throwable;

/**
 * Checks a Connect token that InfoDot itself issued (TokenIssuer), for the few places where InfoDot is the receiver or
 * where a token must be shown back to it as proof: the business context Dot.Brains reads, and the exchange in which
 * Dot.Brains proves the person is asking it right now. Signature, issuer, audience and lifetime, all required.
 */
final class TokenVerifier
{
    /**
     * The token's claims when it is InfoDot's, unexpired and for this audience; null otherwise.
     *
     * @return array<string, mixed>|null
     */
    public function verify(string $jwt, string $audience): ?array
    {
        if ($jwt === '' || strlen($jwt) > 8192) {
            return null;
        }

        try {
            $config = Configuration::forAsymmetricSigner(new Sha256, InMemory::file(Passport::keyPath('oauth-private.key')), InMemory::file(Passport::keyPath('oauth-public.key')));
            $token = $config->parser()->parse($jwt);

            if (! $token instanceof Plain || $token->headers()->get('alg') !== 'RS256') {
                return null;
            }

            $valid = $config->validator()->validate($token,
                new SignedWith($config->signer(), $config->verificationKey()),
                new IssuedBy(rtrim((string) config('app.url'), '/')),
                new PermittedFor($audience),
                new StrictValidAt(new FactoryImmutable, new DateInterval('PT30S')),
            );
        } catch (Throwable) {
            return null;
        }

        return $valid ? $token->claims()->all() : null;
    }

    /**
     * An on-behalf token for this audience, from this caller, naming this person and company with this scope; null otherwise.
     *
     * @return array<string, mixed>|null
     */
    public function onBehalf(string $jwt, string $audience, string $caller, ?string $scope = null): ?array
    {
        $claims = $this->verify($jwt, $audience);

        if ($claims === null || ($claims['use'] ?? null) !== 'on_behalf' || ($claims['azp'] ?? null) !== $caller
            || ! is_string($claims['sub'] ?? null) || ! is_string($claims['company'] ?? null)) {
            return null;
        }

        if ($scope !== null && ! in_array($scope, explode(' ', (string) ($claims['scope'] ?? '')), true)) {
            return null;
        }

        return $claims;
    }
}
