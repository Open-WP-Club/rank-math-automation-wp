<?php
/**
 * The Rank Math SEO classes this plugin uses, for PHPStan only. Rank Math
 * provides the real ones on a site; this file is not part of the plugin.
 *
 * @package RankMathAutomation
 */

namespace RankMath\Sitemap\Providers;

interface Provider {

	/**
	 * @param string $type Sitemap type.
	 * @return bool
	 */
	public function handles_type( $type );

	/**
	 * @param int $max_entries Entries per sitemap.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_index_links( $max_entries );

	/**
	 * @param string $type         Sitemap type.
	 * @param int    $max_entries  Entries per sitemap.
	 * @param int    $current_page Page of the sitemap.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_sitemap_links( $type, $max_entries, $current_page );
}

namespace RankMath\Sitemap;

class Cache {

	/**
	 * @param string|null $type Sitemap type, or every type.
	 * @return void
	 */
	public static function invalidate_storage( $type = null ) {}
}
