<?php
/**
 * A tiny Markdown converter for the bundled handbook (headings, paragraphs, lists, tables, bold, italics, code, links).
 *
 * @package Dinkycal\WP
 */

namespace Dinkycal\WP\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Not a general Markdown parser: it understands exactly what `.doc/USER_GUIDE.md` uses. Everything is escaped first,
 * so the result contains only the tags produced here; links are limited to http(s), mailto and relative targets.
 */
final class MiniMarkdown {

	/**
	 * Convert Markdown to HTML.
	 *
	 * @param string $markdown Markdown text.
	 */
	public static function to_html( string $markdown ): string {
		$lines = (array) preg_split( '/\R/', $markdown );
		$html  = '';
		$count = count( $lines );
		$i     = 0;
		$para  = array();

		while ( $i < $count ) {
			$line = $lines[ $i ];

			if ( '' === trim( $line ) ) {
				$html .= self::paragraph( $para );
				$para  = array();
				++$i;
				continue;
			}

			if ( 1 === preg_match( '/^```/', $line ) ) {
				$html .= self::paragraph( $para );
				$para  = array();
				$code  = array();

				++$i;

				while ( $i < $count && 1 !== preg_match( '/^```/', $lines[ $i ] ) ) {
					$code[] = $lines[ $i ];
					++$i;
				}

				$html .= '<pre><code>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';
				++$i;
				continue;
			}

			if ( 1 === preg_match( '/^(#{1,4})\s+(.*)$/', $line, $match ) ) {
				$html .= self::paragraph( $para );
				$para  = array();
				$level = strlen( $match[1] ) + 1;
				$html .= '<h' . $level . '>' . self::inline( $match[2] ) . '</h' . $level . '>';
				++$i;
				continue;
			}

			if ( 1 === preg_match( '/^\s*\|.*\|\s*$/', $line ) ) {
				$html .= self::paragraph( $para );
				$para  = array();
				$rows  = array();

				while ( $i < $count && 1 === preg_match( '/^\s*\|.*\|\s*$/', $lines[ $i ] ) ) {
					$rows[] = $lines[ $i ];
					++$i;
				}

				$html .= self::table( $rows );
				continue;
			}

			if ( 1 === preg_match( '/^(\s*)(\d+\.|[-*])\s+(.*)$/', $line ) ) {
				$html   .= self::paragraph( $para );
				$para    = array();
				$ordered = 1 === preg_match( '/^\s*\d+\./', $line );
				$items   = array();

				while ( $i < $count && 1 === preg_match( '/^\s*(?:\d+\.|[-*])\s+(.*)$/', $lines[ $i ], $item ) ) {
					$items[] = '<li>' . self::inline( $item[1] ) . '</li>';
					++$i;
				}

				$tag   = $ordered ? 'ol' : 'ul';
				$html .= '<' . $tag . '>' . implode( '', $items ) . '</' . $tag . '>';
				continue;
			}

			$para[] = trim( $line );
			++$i;
		}

		return $html . self::paragraph( $para );
	}

	/**
	 * A paragraph from its lines (empty string for no lines).
	 *
	 * @param string[] $lines Lines.
	 */
	private static function paragraph( array $lines ): string {
		return array() === $lines ? '' : '<p>' . self::inline( implode( ' ', $lines ) ) . '</p>';
	}

	/**
	 * A Markdown table (header, separator, rows).
	 *
	 * @param string[] $rows Table lines.
	 */
	private static function table( array $rows ): string {
		$cells = static fn ( string $row ): array => array_map( 'trim', explode( '|', trim( trim( $row ), '|' ) ) );
		$head  = $cells( $rows[0] );
		$body  = array_slice( $rows, 1 );

		if ( array() !== $body && 1 === preg_match( '/^\s*\|[\s:|-]+\|\s*$/', $body[0] ) ) {
			array_shift( $body );
		}

		$html = '<table class="widefat striped"><thead><tr>';

		foreach ( $head as $cell ) {
			$html .= '<th scope="col">' . self::inline( $cell ) . '</th>';
		}

		$html .= '</tr></thead><tbody>';

		foreach ( $body as $row ) {
			$html .= '<tr>';

			foreach ( $cells( $row ) as $cell ) {
				$html .= '<td>' . self::inline( $cell ) . '</td>';
			}

			$html .= '</tr>';
		}

		return $html . '</tbody></table>';
	}

	/**
	 * Inline formatting on escaped text.
	 *
	 * @param string $text Text.
	 */
	private static function inline( string $text ): string {
		$text = esc_html( $text );
		$text = (string) preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		$text = (string) preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text );
		$text = (string) preg_replace( '/(?<![\w*])\*([^*\s][^*]*)\*(?![\w*])/', '<em>$1</em>', $text );

		return (string) preg_replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)\)/',
			static function ( array $found ): string {
				$url = html_entity_decode( $found[2], ENT_QUOTES );

				if ( 1 !== preg_match( '#^(https?://|mailto:|/|\#)#i', $url ) ) {
					return $found[1];
				}

				return '<a href="' . esc_url( $url ) . '">' . $found[1] . '</a>';
			},
			$text
		);
	}
}
