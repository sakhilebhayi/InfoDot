<?php

namespace App\Http\Middleware\Oidc;

use App\Services\Sso\PlatformContext;
use App\Support\Branding\PlatformBrandingView;
use App\Support\Branding\SharePicture;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A chat that is given a platform's sign-in link fetches it to build a preview. It follows the redirects but keeps no
 * cookies, so by the time it reaches /login the session that names the platform (PlatformContext) is gone and it sees
 * InfoDot's own page. This answers it at /oauth/authorize, the last address that still names the platform, with a small
 * page that holds the share tags and nothing else: no form, no session flow, no code.
 *
 * It runs after the house rules and believes the request only on PlatformContext's own judgement (a registered, active
 * platform and a redirect address it registered), so a link cannot borrow a platform's picture. The visitor's word for
 * being a chat is taken because nothing is gained by lying: the page is public words and a public picture. Everyone else,
 * and any platform without a picture, carries on to sign in as before.
 */
class AnswerLinkPreview
{
    /** The fetchers of the chats and feeds, by how they name themselves. In-app browsers, which carry people, do not match. */
    private const FETCHERS = '~^WhatsApp/|facebookexternalhit/|\bFacebot\b|Twitterbot/|LinkedInBot/|Slackbot|TelegramBot|Discordbot/|SkypeUriPreview|Pinterestbot/|redditbot/~';

    public function __construct(private readonly PlatformContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $request->user() !== null || preg_match(self::FETCHERS, (string) $request->userAgent()) !== 1) {
            return $next($request);
        }

        $platform = $this->context->platformFor($request->fullUrl());
        $picture = $platform !== null ? SharePicture::for((string) $platform->slug) : null;

        if ($platform === null || $picture === null) {
            return $next($request);
        }

        return response()
            ->view('auth.link-preview', [
                'brand' => PlatformBrandingView::forPlatform($platform),
                'picture' => $picture,
                'title' => $request->query('prompt') === 'create' ? 'Create your account' : 'Sign in',
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Vary', 'User-Agent');
    }
}
