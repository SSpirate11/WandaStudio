<?php

namespace MediaWiki\Extension\WandaStudio;

use MediaWiki\Content\TextContent;
use MediaWiki\Context\IContextSource;
use MediaWiki\MediaWikiServices;
use MediaWiki\Revision\RevisionRecord;
use MediaWiki\Revision\SlotRecord;
use MediaWiki\Title\Title;

/**
 * Collects bounded, permission-checked wiki page text for Wanda Studio.
 * Every source is gated by PermissionManager::userCan('read', ...) and
 * WandaAllowedNamespaces before entering any LLM prompt.
 */
class StudioSourceCollector {
	public const MAX_PAGES = 15;
	public const MAX_TOTAL_CHARS = 60000;
	public const MAX_PAGE_CHARS = 12000;

	/** @var IContextSource */
	private $context;

	public function __construct( IContextSource $context ) {
		$this->context = $context;
	}

	/**
	 * @param string[] $pageNames Explicit wiki page titles
	 * @param string $categoryName Optional Category name (with or without Category: prefix)
	 * @return array{sources:array<int,array{title:string,href:string,text:string}>,skipped:string[],truncated:bool}
	 */
	public function collect( array $pageNames, string $categoryName = '' ): array {
		$services = MediaWikiServices::getInstance();
		$permMgr = $services->getPermissionManager();
		$revLookup = $services->getRevisionLookup();
		$user = $this->context->getUser();
		$config = $this->context->getConfig();
		$allowedNamespaces = $config->has( 'WandaAllowedNamespaces' )
			? array_map( 'intval', (array)( $config->get( 'WandaAllowedNamespaces' ) ?? [] ) )
			: [];

		$candidates = [];
		foreach ( $pageNames as $raw ) {
			$name = trim( $raw );
			if ( $name !== '' ) {
				$candidates[] = $name;
			}
		}

		$categoryName = trim( $categoryName );
		if ( $categoryName !== '' ) {
			$catText = preg_replace( '/^Category:/i', '', $categoryName );
			$catTitle = Title::makeTitleSafe( NS_CATEGORY, $catText );
			if ( $catTitle && $permMgr->userCan( 'read', $user, $catTitle ) ) {
				$dbr = $services->getConnectionProvider()->getReplicaDatabase();
				$res = $dbr->newSelectQueryBuilder()
					->select( [ 'page_namespace', 'page_title' ] )
					->from( 'categorylinks' )
					->join( 'page', null, 'cl_from = page_id' )
					->where( [ 'cl_to' => $catTitle->getDBkey() ] )
					->limit( self::MAX_PAGES )
					->caller( __METHOD__ )
					->fetchResultSet();
				foreach ( $res as $row ) {
					$t = Title::makeTitleSafe( (int)$row->page_namespace, $row->page_title );
					if ( $t ) {
						$candidates[] = $t->getPrefixedText();
					}
				}
			}
		}

		$seen = [];
		$rawCollected = [];
		$skipped = [];
		$truncated = false;

		foreach ( $candidates as $name ) {
			$title = Title::newFromText( $name );
			if ( !$title || !$title->exists() ) {
				$skipped[] = $name;
				continue;
			}
			$canonical = $title->getPrefixedText();
			if ( isset( $seen[$canonical] ) ) {
				continue;
			}
			$seen[$canonical] = true;

			if ( !empty( $allowedNamespaces ) && !in_array( $title->getNamespace(), $allowedNamespaces, true ) ) {
				$skipped[] = $canonical;
				continue;
			}
			if ( !$permMgr->userCan( 'read', $user, $title ) ) {
				$skipped[] = $canonical;
				continue;
			}
			if ( count( $rawCollected ) >= self::MAX_PAGES ) {
				$truncated = true;
				break;
			}

			// Resolve up to 2 redirect hops safely with full permission + namespace re-checks.
			$resolvedTitle = $title;
			$content = null;
			for ( $hop = 0; $hop < 3; $hop++ ) {
				$rev = $revLookup->getRevisionByTitle( $resolvedTitle );
				$content = $rev ? $rev->getContent( SlotRecord::MAIN, RevisionRecord::FOR_PUBLIC ) : null;
				if ( !( $content instanceof TextContent ) ) {
					$content = null;
					break;
				}
				$redirectTarget = $content->getRedirectTarget();
				if ( !$redirectTarget || !$redirectTarget->exists() ) {
					break;
				}
				$targetCanonical = $redirectTarget->getPrefixedText();
				if ( !empty( $allowedNamespaces ) && !in_array( $redirectTarget->getNamespace(), $allowedNamespaces, true ) ) {
					$content = null;
					break;
				}
				if ( !$permMgr->userCan( 'read', $user, $redirectTarget ) ) {
					$content = null;
					break;
				}
				$resolvedTitle = $redirectTarget;
				$canonical = $targetCanonical;
			}

			if ( !( $content instanceof TextContent ) ) {
				$skipped[] = $name;
				continue;
			}
			// Avoid duplicates if a redirect resolved to an already-collected page.
			if ( $resolvedTitle !== $title && isset( $seen[$canonical] ) ) {
				continue;
			}
			$seen[$canonical] = true;

			$text = self::cleanWikitext( $content->getText() );
			if ( $text === '' ) {
				$skipped[] = $canonical;
				continue;
			}

			$rawCollected[] = [
				'title' => $canonical,
				'href' => $resolvedTitle->getLocalURL(),
				'text' => $text,
				'excerpt' => self::buildExcerpt( $text ),
				'len' => mb_strlen( $text, 'UTF-8' ),
			];
		}

		// Fair dynamic character budgeting across all collected pages:
		// Short pages take what they need; remaining budget flows to longer pages
		// (so 1 huge 60k-char page gets the full 60k budget instead of a fixed 12k cap).
		$budgets = self::allocateCharBudgets( $rawCollected, self::MAX_TOTAL_CHARS );
		$sources = [];
		foreach ( $rawCollected as $idx => $item ) {
			$budget = $budgets[$idx];
			$text = $item['text'];
			if ( $item['len'] > $budget ) {
				$text = self::condenseLongText( $text, $budget );
				$truncated = true;
			}
			$sources[] = [
				'title' => $item['title'],
				'href' => $item['href'],
				'text' => $text,
				'excerpt' => $item['excerpt'],
			];
		}

		return [
			'sources' => $sources,
			'skipped' => array_values( array_unique( $skipped ) ),
			'truncated' => $truncated,
		];
	}

	/**
	 * Water-filling fair budget allocator: short pages keep their full text,
	 * and leftover budget is redistributed evenly to longer pages.
	 *
	 * @param array<int,array{len:int}> $items
	 * @param int $totalBudget
	 * @return array<int,int>
	 */
	private static function allocateCharBudgets( array $items, int $totalBudget ): array {
		$count = count( $items );
		if ( $count === 0 ) {
			return [];
		}
		$budgets = array_fill( 0, $count, 0 );
		$remainingIndices = array_keys( $items );
		$remainingBudget = $totalBudget;

		while ( !empty( $remainingIndices ) && $remainingBudget > 0 ) {
			$share = (int)floor( $remainingBudget / count( $remainingIndices ) );
			if ( $share <= 0 ) {
				break;
			}
			$nextRemaining = [];
			$progressed = false;
			foreach ( $remainingIndices as $i ) {
				if ( $items[$i]['len'] <= $share ) {
					$budgets[$i] = $items[$i]['len'];
					$remainingBudget -= $items[$i]['len'];
					$progressed = true;
				} else {
					$nextRemaining[] = $i;
				}
			}
			if ( !$progressed ) {
				// All remaining pages exceed $share — give each an equal share.
				foreach ( $nextRemaining as $i ) {
					$budgets[$i] = $share;
				}
				break;
			}
			$remainingIndices = $nextRemaining;
		}

		return $budgets;
	}

	/**
	 * Condense an oversized article while preserving lead (60%), middle highlights (25%),
	 * and late sections/conclusion (15%) instead of blind front-truncation.
	 */
	private static function condenseLongText( string $text, int $budget ): string {
		$len = mb_strlen( $text, 'UTF-8' );
		if ( $len <= $budget ) {
			return $text;
		}
		if ( $budget < 1200 ) {
			return mb_substr( $text, 0, max( 200, $budget - 20 ), 'UTF-8' ) . "\n[...truncated...]";
		}
		$marker = "\n\n[...middle section condensed for context budget...]\n\n";
		$usable = $budget - ( mb_strlen( $marker, 'UTF-8' ) * 2 );
		$headLen = (int)floor( $usable * 0.60 );
		$midLen = (int)floor( $usable * 0.25 );
		$tailLen = max( 200, $usable - $headLen - $midLen );

		$head = mb_substr( $text, 0, $headLen, 'UTF-8' );
		$midStart = (int)floor( ( $len - $midLen ) / 2 );
		$mid = mb_substr( $text, $midStart, $midLen, 'UTF-8' );
		$tail = mb_substr( $text, max( 0, $len - $tailLen ), $tailLen, 'UTF-8' );

		return trim( $head ) . $marker . trim( $mid ) . $marker . trim( $tail );
	}

	/**
	 * Strip noisy MediaWiki markup (comments, <ref>, <gallery>, navboxes, Category/File links,
	 * magic words) and compact large {{Infobox ...}} blocks so the budget holds far more real prose.
	 */
	public static function cleanWikitext( string $raw ): string {
		$text = $raw;
		// Strip HTML comments (security + noise)
		$text = preg_replace( '/<!--.*?-->/s', '', $text ) ?? $text;
		// Strip <ref>...</ref>, self-closing <ref .../>, <references .../>, <gallery>...</gallery>, <noinclude>...</noinclude>
		$text = preg_replace( '/<ref\b[^>]*>.*?<\/ref>/is', '', $text ) ?? $text;
		$text = preg_replace( '/<ref\b[^>]*\/>/i', '', $text ) ?? $text;
		$text = preg_replace( '/<references\b[^>]*\/?>/i', '', $text ) ?? $text;
		$text = preg_replace( '/<gallery\b[^>]*>.*?<\/gallery>/is', '', $text ) ?? $text;
		$text = preg_replace( '/<noinclude\b[^>]*>.*?<\/noinclude>/is', '', $text ) ?? $text;
		// Compact/strip top-level MediaWiki templates (Infobox -> key/value summary; Navbox/Reflist/etc. -> removed)
		$text = self::cleanTemplates( $text );
		// Strip [[Category:...]], [[File:...]], [[Image:...]]
		$text = preg_replace( '/\[\[(?:Category|File|Image):[^\]]+\]\]/i', '', $text ) ?? $text;
		// Unwrap [[Target|Label]] -> Label and [[Target]] -> Target
		$text = preg_replace( '/\[\[[^\]|]+\|([^\]]+)\]\]/', '$1', $text ) ?? $text;
		$text = preg_replace( '/\[\[([^\]]+)\]\]/', '$1', $text ) ?? $text;
		// Strip magic words like __TOC__, __NOTOC__
		$text = preg_replace( '/__[A-Z]+__/', '', $text ) ?? $text;
		// Collapse 3+ blank lines to 2
		$text = preg_replace( "/\n{3,}/", "\n\n", $text ) ?? $text;
		return trim( $text );
	}

	/**
	 * Balanced-brace template cleaner:
	 * - Removes pure boilerplate templates (Navbox, Reflist, Short description, Authority control, etc.)
	 * - Compacts {{Infobox ...}} into concise "Key: Value" lines so factual stats are kept without bloat.
	 */
	private static function cleanTemplates( string $text ): string {
		$out = '';
		$len = strlen( $text );
		$i = 0;
		while ( $i < $len ) {
			if ( $i + 1 < $len && $text[$i] === '{' && $text[$i + 1] === '{' ) {
				$depth = 0;
				$start = $i;
				$j = $i;
				while ( $j < $len ) {
					if ( $j + 1 < $len && $text[$j] === '{' && $text[$j + 1] === '{' ) {
						$depth++;
						$j += 2;
					} elseif ( $j + 1 < $len && $text[$j] === '}' && $text[$j + 1] === '}' ) {
						$depth--;
						$j += 2;
						if ( $depth === 0 ) {
							break;
						}
					} else {
						$j++;
					}
				}
				if ( $depth === 0 ) {
					$tpl = substr( $text, $start, $j - $start );
					$inner = trim( substr( $tpl, 2, -2 ) );
					$name = strtolower( trim( strtok( $inner, "|\n" ) ?: '' ) );
					if ( str_starts_with( $name, 'infobox' ) ) {
						$out .= self::compactInfobox( $inner ) . "\n";
					} elseif ( preg_match( '/^(?:navbox|reflist|authority control|short description|use [a-z ]+ dates|citation needed|cn|sfn|cite |portal|commons category|official website|coord|featured article|good article|pp-|hatnote|about|for|redirect|main|see also)/i', $name ) ) {
						// Drop boilerplate template
					} else {
						// Keep short inline templates (e.g. {{convert|...}}), drop huge unknown templates
						if ( strlen( $tpl ) <= 180 ) {
							$out .= $tpl;
						}
					}
					$i = $j;
					continue;
				}
			}
			$out .= $text[$i];
			$i++;
		}
		return $out;
	}

	/**
	 * Convert a verbose {{Infobox ...}} into a compact factual summary block.
	 */
	private static function compactInfobox( string $inner ): string {
		$lines = preg_split( '/\r?\n/', $inner ) ?: [];
		$facts = [];
		foreach ( $lines as $line ) {
			if ( preg_match( '/^\s*\|\s*([a-zA-Z0-9_\- ]{2,35})\s*=\s*(.+)$/', $line, $m ) ) {
				$key = trim( $m[1] );
				$val = trim( $m[2] );
				// Skip image/styling/caption fields
				if ( preg_match( '/^(?:image|logo|map|pushpin|caption|alt|module|width|height|style|color|background|coordinates)/i', $key ) ) {
					continue;
				}
				$val = preg_replace( '/\{\{[^}]+\}\}/', '', $val ) ?? $val;
				$val = trim( strip_tags( $val ) );
				if ( $val !== '' && strlen( $val ) <= 160 ) {
					$facts[] = ucfirst( str_replace( '_', ' ', $key ) ) . ': ' . $val;
				}
			}
			if ( count( $facts ) >= 18 ) {
				break;
			}
		}
		return empty( $facts ) ? '' : "[Key Facts]\n" . implode( "\n", $facts ) . "\n";
	}

	/**
	 * Build a clean ~240-character prose preview for inline citation tooltips.
	 */
	public static function buildExcerpt( string $cleanText ): string {
		// Remove full wiki tables {| ... |} and compacted [Key Facts] infobox blocks before picking prose
		$noTables = preg_replace( '/\{\|.*?\|\}/s', '', $cleanText ) ?? $cleanText;
		$noTables = preg_replace( '/\[Key Facts\].*?(?:\n\n|\z)/s', '', $noTables ) ?? $noTables;
		$lines = preg_split( '/\r?\n/', $noTables ) ?: [];
		$prose = [];
		foreach ( $lines as $line ) {
			$t = trim( $line );
			if ( $t === '' || preg_match( '/^(?:={2,}|\{\{|\{\||\||!|\}\}|<references)/i', $t ) ) {
				continue;
			}
			$t = preg_replace( "/'''|''/", '', $t ) ?? $t;
			$t = preg_replace( '/^\*+\s*/', '', $t ) ?? $t;
			if ( $t === '' ) {
				continue;
			}
			$prose[] = $t;
			if ( mb_strlen( implode( ' ', $prose ), 'UTF-8' ) >= 240 ) {
				break;
			}
		}
		$joined = trim( implode( ' ', $prose ) );
		if ( mb_strlen( $joined, 'UTF-8' ) > 240 ) {
			$joined = mb_substr( $joined, 0, 237, 'UTF-8' ) . '…';
		}
		return $joined;
	}

	/**
	 * Serialize collected sources into a fenced, untrusted-data XML-like block.
	 * Closing tags inside page text are neutralized to prevent prompt breakout.
	 *
	 * @param array<int,array{title:string,href:string,text:string}> $sources
	 * @return string
	 */
	public static function formatFencedContext( array $sources ): string {
		$parts = [];
		foreach ( $sources as $idx => $src ) {
			$safeTitle = str_replace( [ '<', '>' ], '', $src['title'] );
			$safeText = str_ireplace( '</source_document>', '<\/source_document>', $src['text'] );
			$safeText = str_ireplace( '</source_documents>', '<\/source_documents>', $safeText );
			$id = $idx + 1;
			$parts[] = "<source_document id=\"S{$id}\" title=\"{$safeTitle}\">\n{$safeText}\n</source_document>";
		}
		return "<source_documents>\n" . implode( "\n\n", $parts ) . "\n</source_documents>";
	}
}
