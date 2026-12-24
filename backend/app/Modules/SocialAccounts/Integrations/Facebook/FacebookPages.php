<?php

namespace App\Modules\SocialAccounts\Integrations\Facebook;

use App\Exceptions\DomainException;
use App\Modules\SocialAccounts\Integrations\Support\ProviderHttp;

/**
 * The Facebook Pages a user token reaches: the Pages from /me/accounts
 * (every result page), then the Pages owned by or shared with the person's
 * Business Manager accounts, deduplicated by Page id. Business Manager
 * listing needs business_management; when it fails, the /me/accounts Pages
 * are still returned. One listing makes at most MAX_REQUESTS Graph calls in
 * total and returns what it collected by then, so a login with many
 * businesses cannot spend the app's shared Graph quota. listing() says
 * whether either shortcut was taken, so a sync does not take a Page left out
 * of a partial listing for a Page the login lost.
 */
final class FacebookPages
{
    public const MAX_REQUESTS = 50;

    private const GRAPH = 'https://graph.facebook.com/v21.0';

    private const FIELDS = 'id,name,username,picture{url},access_token,tasks,instagram_business_account{id,username,name,profile_picture_url}';

    /** Guards against a provider that keeps returning a next page. */
    private const MAX_RESULT_PAGES = 20;

    /** @return list<array<string, mixed>> */
    public static function list(string $userToken): array
    {
        return self::listing($userToken)['pages'];
    }

    /**
     * The Pages, and false for complete when Business Manager could not be
     * read or a listing stopped before its last result page.
     *
     * @return array{pages: list<array<string, mixed>>, complete: bool}
     */
    public static function listing(string $userToken): array
    {
        $pages = [];
        $budget = self::MAX_REQUESTS;
        $complete = true;

        foreach ([...self::accountPages($userToken, $budget, $complete), ...self::businessPages($userToken, $budget, $complete)] as $page) {
            $id = $page['id'] ?? null;

            if (is_string($id) && $id !== '' && ! isset($pages[$id])) {
                $pages[$id] = $page;
            }
        }

        return ['pages' => array_values($pages), 'complete' => $complete];
    }

    /** @return list<array<string, mixed>> */
    private static function accountPages(string $userToken, int &$budget, bool &$complete): array
    {
        return self::paged(self::GRAPH.'/me/accounts?'.http_build_query(['fields' => self::FIELDS, 'limit' => 100]), $userToken, $budget, $complete);
    }

    /** @return list<array<string, mixed>> */
    private static function businessPages(string $userToken, int &$budget, bool &$complete): array
    {
        try {
            $pages = [];

            foreach (self::paged(self::GRAPH.'/me/businesses?'.http_build_query(['fields' => 'id', 'limit' => 100]), $userToken, $budget, $complete) as $business) {
                $businessId = $business['id'] ?? null;

                if (! is_string($businessId) || $businessId === '') {
                    continue;
                }

                foreach (['owned_pages', 'client_pages'] as $edge) {
                    $url = self::GRAPH.'/'.rawurlencode($businessId).'/'.$edge.'?'.http_build_query(['fields' => self::FIELDS, 'limit' => 100]);
                    $pages = [...$pages, ...self::paged($url, $userToken, $budget, $complete)];
                }
            }

            return $pages;
        } catch (DomainException) {
            $complete = false;

            return [];
        }
    }

    /**
     * Follows paging.next until Graph stops returning one, or the listing's
     * request budget runs out (which leaves the listing incomplete).
     *
     * @return list<array<string, mixed>>
     */
    private static function paged(string $url, string $userToken, int &$budget, bool &$complete): array
    {
        $items = [];

        for ($page = 0; $page < self::MAX_RESULT_PAGES && $url !== null && $budget > 0; $page++) {
            $budget--;
            $response = ProviderHttp::get($url, ['Authorization' => 'Bearer '.$userToken]);

            foreach (is_array($response['data'] ?? null) ? $response['data'] : [] as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }

            $next = $response['paging']['next'] ?? null;
            $url = is_string($next) && str_starts_with($next, self::GRAPH.'/') ? $next : null;
        }

        if ($url !== null) {
            $complete = false;
        }

        return $items;
    }
}
