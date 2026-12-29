<?php

declare(strict_types=1);

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

// Register sitemap settings
add_action('admin_init', 'wrms_register_sitemap_settings');
function wrms_register_sitemap_settings(): void
{
    register_setting('wrms_sitemap_options_group', 'wrms_additional_sitemaps', 'wrms_sanitize_sitemap_urls');
    register_setting('wrms_sitemap_options_group', 'wrms_additional_urls', 'wrms_sanitize_sitemap_urls');
}

// Sanitize sitemap and URL inputs
function wrms_sanitize_sitemap_urls(mixed $input): array
{
    $sanitized_input = [];
    if (is_array($input)) {
        foreach ($input as $url) {
            $url = esc_url_raw(trim((string) $url));
            if ($url !== '') {
                $sanitized_input[] = $url;
            }
        }
    }
    return $sanitized_input;
}

/**
 * The URLs saved under an option, without empty rows.
 */
function wrms_saved_sitemap_urls(string $option): array
{
    $urls = get_option($option, []);
    return is_array($urls) ? array_values(array_filter(array_map('strval', $urls))) : [];
}

/*
 * Rank Math builds the index itself and passes this filter an empty string:
 * whatever it returns is appended before </sitemapindex>. The extra sitemaps
 * go in as <sitemap> entries; the extra URLs are pages, not sitemaps, so they
 * get a sitemap of their own (wrms-extra-sitemap.xml, from the provider below)
 * that Rank Math lists in the index.
 */
add_filter('rank_math/sitemap/index', 'wrms_modify_rankmath_sitemap');
function wrms_modify_rankmath_sitemap(mixed $index): string
{
    $index = (string) $index;

    foreach (wrms_saved_sitemap_urls('wrms_additional_sitemaps') as $sitemap_url) {
        $index .= "\t<sitemap>\n\t\t<loc>" . htmlspecialchars($sitemap_url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n\t</sitemap>\n";
    }

    return $index;
}

add_filter('rank_math/sitemap/providers', 'wrms_add_sitemap_provider');
function wrms_add_sitemap_provider(mixed $providers): array
{
    $providers = is_array($providers) ? $providers : [];

    if (interface_exists('\\RankMath\\Sitemap\\Providers\\Provider')) {
        require_once WRMS_PLUGIN_DIR . 'includes/class-wrms-sitemap-provider.php';
        $providers[] = new WRMS_Sitemap_Provider();
    }

    return $providers;
}

// Rank Math caches the sitemaps: rebuild them when the lists change.
add_action('update_option_wrms_additional_sitemaps', 'wrms_invalidate_sitemap_cache');
add_action('update_option_wrms_additional_urls', 'wrms_invalidate_sitemap_cache');
add_action('add_option_wrms_additional_sitemaps', 'wrms_invalidate_sitemap_cache');
add_action('add_option_wrms_additional_urls', 'wrms_invalidate_sitemap_cache');
function wrms_invalidate_sitemap_cache(): void
{
    if (class_exists('\\RankMath\\Sitemap\\Cache')) {
        \RankMath\Sitemap\Cache::invalidate_storage();
    }
}
