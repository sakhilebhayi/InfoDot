<?php

namespace App\Services\Connect;

use App\Models\Team;
use App\Models\User;
use App\Support\TeamRoles;
use DateTimeImmutable;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;

/**
 * Signs the short-lived tokens one platform shows another (R-81). Same key, same `kid` and same issuer as the sign-in
 * tokens, so a platform checks them offline with the public keys it already fetches for sign-in (/oauth/jwks).
 *
 * Two kinds, told apart by the `use` claim:
 *  - `service`: the calling platform acting as itself. `sub` is `platform:<caller>`.
 *  - `on_behalf`: the calling platform acting for a person in one company. `sub` is the person's uuid, and the token
 *    names the company and the person's role in it, so the receiver applies that person's own permissions.
 *
 * Every token names one receiver (`aud`), the caller (`azp`) and the permitted scopes, and lives for minutes.
 */
final class TokenIssuer
{
    /** @param  list<string>  $scopes */
    public function service(string $caller, string $receiver, array $scopes): string
    {
        return $this->sign($receiver, 'platform:'.$caller, ['azp' => $caller, 'use' => 'service', 'scope' => implode(' ', $scopes)]);
    }

    /** @param  list<string>  $scopes */
    public function onBehalf(string $caller, string $receiver, array $scopes, User $person, Team $company): string
    {
        return $this->sign($receiver, (string) $person->uuid, [
            'azp' => $caller,
            'use' => 'on_behalf',
            'scope' => implode(' ', $scopes),
            'company' => (string) $company->uuid,
            ...TeamRoles::payload($person->ownsTeam($company) ? TeamRoles::OWNER : ($person->teamRole($company)?->key)),
        ]);
    }

    public function ttl(): int
    {
        return max(30, (int) config('connect.token_ttl', 300));
    }

    /** @param  array<string, string|null>  $claims */
    private function sign(string $audience, string $subject, array $claims): string
    {
        $config = Configuration::forSymmetricSigner(new Sha256, InMemory::file(Passport::keyPath('oauth-private.key')));
        $now = new DateTimeImmutable;

        $builder = $config->builder()
            ->issuedBy(rtrim((string) config('app.url'), '/'))
            ->permittedFor($audience)
            ->relatedTo($subject)
            ->issuedAt($now)
            ->canOnlyBeUsedAfter($now)
            ->expiresAt($now->modify('+'.$this->ttl().' seconds'))
            ->identifiedBy((string) Str::uuid())
            ->withHeader('typ', 'at+jwt');

        foreach ($claims as $name => $value) {
            if ($name !== '' && $value !== null) {
                $builder = $builder->withClaim($name, $value);
            }
        }

        if ($kid = config('openid.token_headers.kid')) {
            $builder = $builder->withHeader('kid', $kid);
        }

        return $builder->getToken($config->signer(), $config->signingKey())->toString();
    }
}
