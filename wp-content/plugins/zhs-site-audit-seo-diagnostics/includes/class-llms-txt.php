<?php
/**
 * ZHS Site Audit and SEO Diagnostics - Virtual /llms.txt Generator & Validator
 *
 * Generates and serves a standards-compliant /llms.txt Markdown index for
 * AI crawlers (ChatGPT, Claude, Gemini, Perplexity) via WordPress rewrite rules
 * without requiring filesystem write permissions.
 *
 * @package    ZHS_Site_Audit_SEO_Diagnostics
 * @subpackage ZHS_Site_Audit_SEO_Diagnostics/includes
 * @author     MD. Ziaul Hasan <https://mdziaulhasan.com/>
 * @license    GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZHS_Audit_LLMS_Txt {

	/**
	 * Option key storing /llms.txt configuration.
	 */
	const OPTION_KEY = 'zhs_audit_llms_settings';

	/**
	 * Option key tracking rewrite rule flush state.
	 */
	const REWRITE_VER_KEY = 'zhs_audit_llms_rewrite_ver';

	/**
	 * Current internal rewrite version.
	 */
	const REWRITE_VERSION = '1.2.0';

	/**
	 * Register WordPress hooks for /llms.txt routing.
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_serve_llms_txt' ), 1 );
	}

	/**
	 * Register rewrite rule for /llms.txt and flush once after version upgrades.
	 */
	public function register_rewrite_rules() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?zhs_llms_txt=1', 'top' );

		$settings = $this->get_settings();
		if ( ! empty( $settings['enabled'] ) && get_option( self::REWRITE_VER_KEY ) !== self::REWRITE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE_VER_KEY, self::REWRITE_VERSION, false );
		}
	}

	/**
	 * Allow custom query variable for virtual /llms.txt requests.
	 *
	 * @param array $vars Existing query vars.
	 * @return array
	 */
	public function register_query_var( $vars ) {
		$vars[] = 'zhs_llms_txt';
		return $vars;
	}

	/**
	 * Serve /llms.txt response when enabled and requested.
	 */
	public function maybe_serve_llms_txt() {
		$is_query_match = ( 1 === (int) get_query_var( 'zhs_llms_txt' ) );
		$is_path_match  = false;

		if ( ! $is_query_match && isset( $_SERVER['REQUEST_URI'] ) ) {
			$raw_uri  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			$req_path = wp_parse_url( $raw_uri, PHP_URL_PATH );
			$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			$expected  = trailingslashit( $home_path ) . 'llms.txt';
			if ( $req_path && ( $req_path === $expected || '/llms.txt' === $req_path ) ) {
				$is_path_match = true;
			}
		}

		if ( ! $is_query_match && ! $is_path_match ) {
			return;
		}

		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		// Do not override a physical llms.txt if one was explicitly uploaded.
		if ( $this->has_physical_file() ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		header( 'Cache-Control: public, max-age=3600' );

		$output = $this->generate_content( $settings );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain-text llms.txt markdown output; all lines sanitized with wp_strip_all_tags() and esc_url_raw().
		echo $output;
		exit;
	}

	/**
	 * Check whether a physical llms.txt file exists in ABSPATH.
	 *
	 * @return bool
	 */
	public function has_physical_file() {
		return defined( 'ABSPATH' ) && file_exists( ABSPATH . 'llms.txt' );
	}

	/**
	 * Retrieve /llms.txt configuration merged with defaults.
	 *
	 * @return array
	 */
	public function get_settings() {
		$defaults = array(
			'enabled'       => false,
			'include_pages' => true,
			'include_posts' => true,
			'custom_notes'  => '',
		);

		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		return wp_parse_args( $saved, $defaults );
	}

	/**
	 * Sanitize and persist /llms.txt settings.
	 *
	 * @param array $input Raw user settings.
	 * @return array Updated settings.
	 */
	public function update_settings( $input ) {
		$current = $this->get_settings();

		$updated = array(
			'enabled'       => isset( $input['enabled'] ) ? (bool) $input['enabled'] : (bool) $current['enabled'],
			'include_pages' => isset( $input['include_pages'] ) ? (bool) $input['include_pages'] : (bool) $current['include_pages'],
			'include_posts' => isset( $input['include_posts'] ) ? (bool) $input['include_posts'] : (bool) $current['include_posts'],
			'custom_notes'  => isset( $input['custom_notes'] ) ? sanitize_textarea_field( (string) $input['custom_notes'] ) : $current['custom_notes'],
		);

		update_option( self::OPTION_KEY, $updated, false );
		$this->register_rewrite_rules();
		flush_rewrite_rules( false );
		update_option( self::REWRITE_VER_KEY, self::REWRITE_VERSION, false );

		return $updated;
	}

	/**
	 * Build standards-compliant Markdown content for /llms.txt.
	 *
	 * @param array|null $settings Optional settings override for live preview.
	 * @return string Markdown string.
	 */
	public function generate_content( $settings = null ) {
		if ( null === $settings ) {
			$settings = $this->get_settings();
		}

		$site_name = wp_strip_all_tags( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
		$site_desc = wp_strip_all_tags( html_entity_decode( get_bloginfo( 'description' ), ENT_QUOTES, 'UTF-8' ) );
		$home_url  = esc_url_raw( home_url( '/' ) );

		if ( empty( $site_name ) ) {
			$site_name = wp_parse_url( $home_url, PHP_URL_HOST );
		}

		$lines   = array();
		$lines[] = '# ' . $site_name;
		$lines[] = '';

		if ( ! empty( $site_desc ) ) {
			$lines[] = '> ' . $site_desc;
			$lines[] = '';
		}

		$lines[] = 'Canonical Website: ' . $home_url;

		if ( ! empty( $settings['custom_notes'] ) ) {
			$notes = trim( wp_strip_all_tags( $settings['custom_notes'] ) );
			if ( ! empty( $notes ) ) {
				$lines[] = '';
				$lines[] = '## About & AI Guidance';
				$lines[] = '';
				$lines[] = $notes;
			}
		}

		// Core Pages
		if ( ! empty( $settings['include_pages'] ) ) {
			$pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'posts_per_page' => 15,
					'orderby'        => 'menu_order date',
					'order'          => 'ASC',
				)
			);

			if ( ! empty( $pages ) ) {
				$lines[] = '';
				$lines[] = '## Key Pages';
				$lines[] = '';
				foreach ( $pages as $page ) {
					$title = wp_strip_all_tags( html_entity_decode( get_the_title( $page->ID ), ENT_QUOTES, 'UTF-8' ) );
					$url   = esc_url_raw( get_permalink( $page->ID ) );
					$desc  = $this->extract_short_summary( $page );
					if ( ! empty( $title ) && ! empty( $url ) ) {
						$lines[] = $desc
							? sprintf( '- [%s](%s): %s', $title, $url, $desc )
							: sprintf( '- [%s](%s)', $title, $url );
					}
				}
			}
		}

		// Recent Posts
		if ( ! empty( $settings['include_posts'] ) ) {
			$posts = get_posts(
				array(
					'post_type'      => 'post',
					'post_status'    => 'publish',
					'posts_per_page' => 10,
					'orderby'        => 'date',
					'order'          => 'DESC',
				)
			);

			if ( ! empty( $posts ) ) {
				$lines[] = '';
				$lines[] = '## Recent Articles';
				$lines[] = '';
				foreach ( $posts as $post ) {
					$title = wp_strip_all_tags( html_entity_decode( get_the_title( $post->ID ), ENT_QUOTES, 'UTF-8' ) );
					$url   = esc_url_raw( get_permalink( $post->ID ) );
					$desc  = $this->extract_short_summary( $post );
					if ( ! empty( $title ) && ! empty( $url ) ) {
						$lines[] = $desc
							? sprintf( '- [%s](%s): %s', $title, $url, $desc )
							: sprintf( '- [%s](%s)', $title, $url );
					}
				}
			}
		}

		$lines[] = '';
		$lines[] = '## Discovery & Sitemaps';
		$lines[] = '';
		$lines[] = '- [XML Sitemap](' . esc_url_raw( home_url( '/wp-sitemap.xml' ) ) . ')';
		$lines[] = '- [RSS Feed](' . esc_url_raw( get_bloginfo_rss( 'rss2_url' ) ) . ')';
		$lines[] = '';

		return implode( "\n", $lines );
	}

	/**
	 * Extract concise single-line summary for a post or page.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function extract_short_summary( $post ) {
		$raw = ! empty( $post->post_excerpt ) ? $post->post_excerpt : $post->post_content;
		$raw = strip_shortcodes( (string) $raw );
		$raw = preg_replace( '/<\/(h[1-6]|p|li|div|section|article|blockquote|tr|td|th)>/i', '</$1> ', $raw );
		$raw = wp_strip_all_tags( $raw );
		$raw = trim( preg_replace( '/\s+/', ' ', $raw ) );

		if ( empty( $raw ) ) {
			return '';
		}

		if ( function_exists( 'mb_substr' ) && function_exists( 'mb_strlen' ) ) {
			return mb_strlen( $raw, 'UTF-8' ) > 120 ? mb_substr( $raw, 0, 117, 'UTF-8' ) . '...' : $raw;
		}

		return strlen( $raw ) > 120 ? substr( $raw, 0, 117 ) . '...' : $raw;
	}

	/**
	 * Return full payload for REST responses and UI initialization.
	 *
	 * @return array
	 */
	public function get_status_payload() {
		$settings = $this->get_settings();
		return array(
			'enabled'          => (bool) $settings['enabled'],
			'include_pages'    => (bool) $settings['include_pages'],
			'include_posts'    => (bool) $settings['include_posts'],
			'custom_notes'     => (string) $settings['custom_notes'],
			'url'              => esc_url_raw( home_url( '/llms.txt' ) ),
			'has_physical'     => $this->has_physical_file(),
			'preview_markdown' => $this->generate_content( $settings ),
		);
	}
}
