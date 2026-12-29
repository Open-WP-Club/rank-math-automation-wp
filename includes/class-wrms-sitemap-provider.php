<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Rank Math sitemap of the extra URLs entered under Sitemap Settings, served
 * as wrms-extra-sitemap.xml and listed in the sitemap index while there are any.
 * Loaded only from the rank_math/sitemap/providers filter, once Rank Math's
 * Provider interface exists.
 */
class WRMS_Sitemap_Provider implements \RankMath\Sitemap\Providers\Provider
{
    public const TYPE = 'wrms-extra';

    public function handles_type($type)
    {
        return self::TYPE === $type;
    }

    public function get_index_links($max_entries)
    {
        if (!wrms_saved_sitemap_urls('wrms_additional_urls')) {
            return [];
        }

        return [[
            'loc' => \RankMath\Sitemap\Router::get_base_url(self::TYPE . '-sitemap.xml'),
            'lastmod' => '',
        ]];
    }

    public function get_sitemap_links($type, $max_entries, $current_page)
    {
        return array_map(
            static fn(string $url): array => ['loc' => $url, 'mod' => ''],
            wrms_saved_sitemap_urls('wrms_additional_urls')
        );
    }
}
