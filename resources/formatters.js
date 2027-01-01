'use strict';

/**
 * Safe HTML-escaped rich text & structured parsers for WandaStudio.
 * Handles both Markdown (**bold**, *italic*, * bullets, [Page]) and
 * MediaWiki wikitext ('''bold''', ''italic'', === Heading ===, [[Page]]).
 */

function escapeHtml( str ) {
	return String( str || '' )
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' )
		.replace( /"/g, '&quot;' )
		.replace( /'/g, '&#39;' );
}

function buildSourceMap( sources ) {
	const map = {};
	( sources || [] ).forEach( ( s ) => {
		if ( s && s.title && s.href ) {
			const entry = {
				href: s.href,
				excerpt: s.excerpt || ''
			};
			const rawKey = s.title.trim().toLowerCase();
			const escapedKey = escapeHtml( s.title.trim() ).toLowerCase();
			map[ rawKey ] = entry;
			map[ escapedKey ] = entry;
		}
	} );
	return map;
}

function formatInline( raw, sources ) {
	const sourceMap = buildSourceMap( sources );
	let html = escapeHtml( raw );

	// MediaWiki bold '''...''' and italic ''...'' (must run before single-quote handling)
	html = html.replace( /&#39;&#39;&#39;(.+?)&#39;&#39;&#39;/g, '<strong>$1</strong>' );
	html = html.replace( /&#39;&#39;(.+?)&#39;&#39;/g, '<em>$1</em>' );

	// Markdown bold **...** and italic *...*
	html = html.replace( /\*\*([^*]+?)\*\*/g, '<strong>$1</strong>' );
	html = html.replace( /(^|[\s(])\*([^*\n]+?)\*(?=[\s).,;:!?]|$)/g, '$1<em>$2</em>' );

	// Inline code `...`
	html = html.replace( /`([^`]+?)`/g, '<code class="wn-inline-code">$1</code>' );

	// Wiki links [[Page Title|Label]] or [[Page Title]]
	html = html.replace( /\[\[([^\]|]+?)(?:\|([^\]]+?))?\]\]/g, ( _, target, label ) => {
		const cleanTarget = target.trim();
		const display = ( label || cleanTarget ).trim();
		const entry = sourceMap[ cleanTarget.toLowerCase() ];
		const href = ( entry && entry.href ) ||
			( mw && mw.util && mw.util.getUrl ? mw.util.getUrl( cleanTarget ) : '#' );
		const tip = ( entry && entry.excerpt ) ? ` title="${ escapeHtml( entry.excerpt ) }"` : '';
		return `<a class="wn-inline-cite" href="${ escapeHtml( href ) }"${ tip } target="_blank" rel="noopener noreferrer">${ display }</a>`;
	} );

	// Inline bracket citations [Page Title]
	html = html.replace( /\[([^[\]]{2,80})\]/g, ( match, title ) => {
		const clean = title.trim();
		const entry = sourceMap[ clean.toLowerCase() ];
		if ( entry && entry.href ) {
			const tip = entry.excerpt ? ` title="${ escapeHtml( entry.excerpt ) }"` : '';
			return `<a class="wn-inline-cite" href="${ escapeHtml( entry.href ) }"${ tip } target="_blank" rel="noopener noreferrer">${ clean }</a>`;
		}
		return `<span class="wn-inline-cite-plain">${ clean }</span>`;
	} );

	return html;
}

/**
 * Convert Markdown / Wikitext into clean structured HTML blocks (headings, paragraphs, lists).
 *
 * @param raw
 * @param sources
 */
function renderRichText( raw, sources ) {
	const lines = String( raw || '' ).replace( /\r\n/g, '\n' ).split( '\n' );
	const out = [];
	let inList = false;

	const closeList = () => {
		if ( inList ) {
			out.push( '</ul>' );
			inList = false;
		}
	};

	lines.forEach( ( line ) => {
		const trimmed = line.trim();
		if ( !trimmed ) {
			closeList();
			return;
		}

		// Wikitext or Markdown heading
		const wikiH = trimmed.match( /^={2,4}\s*(.+?)\s*={2,4}$/ );
		const mdH = trimmed.match( /^#{1,4}\s+(.+)$/ );
		if ( wikiH || mdH ) {
			closeList();
			const title = ( wikiH ? wikiH[ 1 ] : mdH[ 1 ] ).trim();
			out.push( `<h4 class="wn-rich-h">${ formatInline( title, sources ) }</h4>` );
			return;
		}

		// Bullet item (*, -, •) or numbered item (1.)
		const bullet = trimmed.match( /^(?:[-*•]|\d+\.)\s+(.+)$/ );
		if ( bullet ) {
			if ( !inList ) {
				out.push( '<ul class="wn-rich-list">' );
				inList = true;
			}
			out.push( `<li>${ formatInline( bullet[ 1 ], sources ) }</li>` );
			return;
		}

		closeList();
		out.push( `<p class="wn-rich-p">${ formatInline( trimmed, sources ) }</p>` );
	} );

	closeList();
	return out.join( '' );
}

/**
 * Split a Briefing Doc into titled editorial sections.
 *
 * @param raw
 * @param sources
 */
function parseBriefingSections( raw, sources ) {
	const lines = String( raw || '' ).replace( /\r\n/g, '\n' ).split( '\n' );
	const sections = [];
	let current = { title: 'Overview', lines: [] };

	lines.forEach( ( line ) => {
		const trimmed = line.trim();
		const wikiH = trimmed.match( /^={2,4}\s*(.+?)\s*={2,4}$/ );
		const mdH = trimmed.match( /^#{1,4}\s+(.+)$/ );
		if ( wikiH || mdH ) {
			if ( current.lines.join( '' ).trim() ) {
				sections.push( current );
			}
			current = { title: ( wikiH ? wikiH[ 1 ] : mdH[ 1 ] ).trim(), lines: [] };
		} else {
			current.lines.push( line );
		}
	} );
	if ( current.lines.join( '' ).trim() ) {
		sections.push( current );
	}

	return sections.map( ( sec, idx ) => ( {
		id: 'sec_' + idx,
		title: sec.title,
		isHighlight: idx === 0 || /summary/i.test( sec.title ),
		html: renderRichText( sec.lines.join( '\n' ), sources )
	} ) );
}

/**
 * Parse a Timeline wikitext/markdown output into chronological milestone items with date badges.
 *
 * @param raw
 * @param sources
 */
function parseTimelineEvents( raw, sources ) {
	const lines = String( raw || '' ).replace( /\r\n/g, '\n' ).split( '\n' );
	const events = [];

	lines.forEach( ( line ) => {
		const trimmed = line.trim();
		if ( !trimmed || /^={2,4}.+={2,4}$/.test( trimmed ) || /^#{1,4}\s/.test( trimmed ) ) {
			return;
		}
		const clean = trimmed.replace( /^(?:[-*•]|\d+\.)\s+/, '' );
		if ( !clean ) {
			return;
		}

		// Pattern 1: Bold lead-in like '''1974:''' or **June 22, 1974:** or '''February 2024''' – ...
		let dateLabel = '';
		let body = clean;
		const leadBold = clean.match( /^(?:'''|\*\*)([^'*]+?)(?:'''|\*\*)\s*[:–—-]\s*(.+)$/ );
		const leadBoldColonInside = clean.match( /^(?:'''|\*\*)([^'*]+?):(?:'''|\*\*)\s*(.+)$/ );
		const plainDate = clean.match( /^((?:[A-Z][a-z]+\s+\d{1,2},?\s+)?(?:1[0-9]{3}|20[0-9]{2})(?:\s*[–-]\s*(?:1[0-9]{3}|20[0-9]{2}|present))?)\s*[:–—-]\s*(.+)$/ );

		if ( leadBoldColonInside ) {
			dateLabel = leadBoldColonInside[ 1 ].trim();
			body = leadBoldColonInside[ 2 ].trim();
		} else if ( leadBold ) {
			dateLabel = leadBold[ 1 ].trim();
			body = leadBold[ 2 ].trim();
		} else if ( plainDate ) {
			dateLabel = plainDate[ 1 ].trim();
			body = plainDate[ 2 ].trim();
		} else {
			const yearMatch = clean.match( /\b(1[0-9]{3}|20[0-9]{2})\b/ );
			dateLabel = yearMatch ? yearMatch[ 1 ] : 'Milestone';
		}

		events.push( {
			date: dateLabel,
			html: formatInline( body, sources )
		} );
	} );

	return events;
}

/**
 * Parse FAQ & Study Guide into 3 Codex-ready buckets: faqs[], glossary[], quiz[].
 *
 * @param raw
 * @param sources
 */
function parseStudyGuide( raw, sources ) {
	const sections = parseBriefingSections( raw, sources );
	const result = {
		faqs: [],
		glossary: [],
		quiz: [],
		fallbackHtml: renderRichText( raw, sources )
	};

	// Re-split raw lines by section type so we can parse Q&A cleanly
	const lines = String( raw || '' ).replace( /\r\n/g, '\n' ).split( '\n' );
	let bucket = 'faq';
	let pendingQ = '';

	const pushQA = ( target, q, a ) => {
		const cleanQ = q
			.replace( /'''|''|\*\*/g, '' )
			.replace( /^(?:Question\s*\d*\s*[:.]\s*|Q\d*\s*[:.]\s*)+/i, '' )
			.trim();
		const cleanA = a
			.replace( /'''|''|\*\*/g, '' )
			.replace( /^(?:Answer\s*\d*\s*[:.]\s*|A\d*\s*[:.]\s*)+/i, '' )
			.trim();
		if ( cleanQ && cleanA ) {
			target.push( {
				question: cleanQ,
				answerHtml: formatInline( cleanA, sources )
			} );
		}
	};

	lines.forEach( ( line ) => {
		const t = line.trim();
		if ( !t ) {
			return;
		}
		const heading = t.match( /^={2,4}\s*(.+?)\s*={2,4}$/ ) || t.match( /^#{1,4}\s+(.+)$/ );
		if ( heading ) {
			pendingQ = '';
			const h = heading[ 1 ].toLowerCase();
			if ( h.includes( 'glossary' ) || h.includes( 'term' ) ) {
				bucket = 'glossary';
			} else if ( h.includes( 'quiz' ) || h.includes( 'check' ) ) {
				bucket = 'quiz';
			} else {
				bucket = 'faq';
			}
			return;
		}

		const item = t.replace( /^(?:[-*•]|\d+\.)\s+/, '' );

		if ( bucket === 'glossary' ) {
			const pair = item.match( /^(?:'''|\*\*)?([^'*:\n]{2,60}?)(?:'''|\*\*)?\s*[:–—-]\s*(.+)$/ );
			if ( pair ) {
				result.glossary.push( {
					term: pair[ 1 ].replace( /'''|\*\*/g, '' ).trim(),
					defHtml: formatInline( pair[ 2 ].trim(), sources )
				} );
			}
			return;
		}

		const target = bucket === 'quiz' ? result.quiz : result.faqs;

		// Single-line "Q: ... A: ..." or "**Question?** Answer..."
		const inlineQA = item.match( /^(?:'''|\*\*)?(?:Q\d*[:.]\s*)?(.+?\?)\s*(?:'''|\*\*)?\s*(?:A\d*[:.]\s*|Answer[:.]\s*|[-–—]\s*)?(.+)$/i );
		if ( inlineQA && inlineQA[ 2 ].trim().length > 3 ) {
			pushQA( target, inlineQA[ 1 ], inlineQA[ 2 ] );
			pendingQ = '';
			return;
		}

		// Multi-line Q followed by A on next line
		if ( /\?\s*(?:'''|\*\*)?$/.test( item ) || /^(?:'''|\*\*)?Q\d*[:.]/i.test( item ) ) {
			pendingQ = item;
		} else if ( pendingQ ) {
			pushQA( target, pendingQ, item );
			pendingQ = '';
		}
	} );

	// Ensure we know whether structured tabs succeeded
	result.hasStructured = (
		result.faqs.length > 0 ||
		result.glossary.length > 0 ||
		result.quiz.length > 0
	);
	result.sectionCount = sections.length;
	return result;
}

module.exports = {
	formatInline,
	renderRichText,
	parseBriefingSections,
	parseTimelineEvents,
	parseStudyGuide
};
