<?php
/**
 * Render uc/article-source.
 *
 * @var array $attributes Block attributes.
 */

$url = isset( $attributes['url'] ) ? esc_url_raw( trim( (string) $attributes['url'] ) ) : '';
if ( $url === '' || ! wp_http_validate_url( $url ) ) {
	return;
}

$embed = wp_oembed_get( $url );
if ( is_string( $embed ) && $embed !== '' ) {
	echo '<figure class="uc-article-source uc-article-source--embed">';
	echo $embed; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- oEmbed HTML is sanitized by WordPress.
	echo '</figure>';
	return;
}

$preview = uc_article_source_preview( $url );
$title   = $preview['title'] !== '' ? $preview['title'] : $url;
$host    = wp_parse_url( $url, PHP_URL_HOST );

echo '<a class="uc-article-source uc-article-source--card" href="' . esc_url( $url ) . '">';
if ( $preview['image'] !== '' ) {
	echo '<img class="uc-article-source__image" src="' . esc_url( $preview['image'] ) . '" alt="" />';
}
echo '<span class="uc-article-source__body">';
echo '<span class="uc-article-source__title">' . esc_html( $title ) . '</span>';
if ( $preview['description'] !== '' ) {
	echo '<span class="uc-article-source__description">' . esc_html( $preview['description'] ) . '</span>';
}
if ( is_string( $host ) && $host !== '' ) {
	echo '<span class="uc-article-source__host">' . esc_html( $host ) . '</span>';
}
echo '</span></a>';
