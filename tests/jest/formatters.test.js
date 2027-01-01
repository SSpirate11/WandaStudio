'use strict';

const formatters = require( '../../resources/formatters.js' );

describe( 'formatters.js', () => {
	const sampleSources = [
		{
			title: 'History of Spaceflight',
			href: '/wiki/History_of_Spaceflight',
			excerpt: 'Spaceflight is the use of astronautics to fly spacecraft.'
		},
		{
			title: 'Quantum Computing & Cryptography',
			href: '/wiki/Quantum_Computing_%26_Cryptography',
			excerpt: 'Quantum computing explores superposition (α|0⟩ + β|1⟩).'
		}
	];

	test( 'escapes raw HTML to prevent XSS', () => {
		const html = formatters.renderRichText( '<script>alert(1)</script> **safe**', sampleSources );
		expect( html ).not.toContain( '<script>' );
		expect( html ).toContain( '&lt;script&gt;alert(1)&lt;/script&gt;' );
		expect( html ).toContain( '<strong>safe</strong>' );
	} );

	test( 'renders clickable inline citations including titles with ampersands and hover tooltips', () => {
		const html = formatters.renderRichText(
			'See [History of Spaceflight] and [Quantum Computing & Cryptography].',
			sampleSources
		);
		expect( html ).toContain( 'href="/wiki/History_of_Spaceflight"' );
		expect( html ).toContain( 'title="Spaceflight is the use of astronautics to fly spacecraft."' );
		expect( html ).toContain( 'href="/wiki/Quantum_Computing_%26_Cryptography"' );
		expect( html ).toContain( 'Quantum Computing &amp; Cryptography</a>' );
	} );

	test( 'parses structured briefing sections with executive summary highlight', () => {
		const raw = [
			'=== Executive Summary ===',
			'Core overview text [History of Spaceflight].',
			'=== Key Facts & Takeaways ===',
			'* Fact one',
			'* Fact two'
		].join( '\n' );
		const sections = formatters.parseBriefingSections( raw, sampleSources );
		expect( sections ).toHaveLength( 2 );
		expect( sections[ 0 ].title ).toBe( 'Executive Summary' );
		expect( sections[ 0 ].isHighlight ).toBe( true );
		expect( sections[ 1 ].title ).toBe( 'Key Facts & Takeaways' );
	} );

	test( 'parses chronological timeline events with dates and rich body', () => {
		const raw = [
			"* '''1957:''' Sputnik 1 launched [[History of Spaceflight]]",
			"* '''1969:''' Apollo 11 landed on the Moon [History of Spaceflight]"
		].join( '\n' );
		const events = formatters.parseTimelineEvents( raw, sampleSources );
		expect( events ).toHaveLength( 2 );
		expect( events[ 0 ].date ).toBe( '1957' );
		expect( events[ 0 ].html ).toContain( 'Sputnik 1' );
		expect( events[ 1 ].date ).toBe( '1969' );
	} );

	test( 'parses FAQ, Glossary, and Self-Check Quiz without corrupting Answer prefixes', () => {
		const raw = [
			'=== Frequently Asked Questions ===',
			'* Q: What launched in 1957?',
			'* A: Sputnik 1 [History of Spaceflight].',
			'=== Key Glossary Terms ===',
			'* Qubit: Quantum bit [Quantum Computing & Cryptography]',
			'=== Self-Check Quiz ===',
			'* Q: Which mission landed in 1969?',
			'* Answer: Apollo 11 [History of Spaceflight].'
		].join( '\n' );
		const guide = formatters.parseStudyGuide( raw, sampleSources );
		expect( guide.hasStructured ).toBe( true );
		expect( guide.faqs ).toHaveLength( 1 );
		expect( guide.glossary ).toHaveLength( 1 );
		expect( guide.glossary[ 0 ].term ).toBe( 'Qubit' );
		expect( guide.quiz ).toHaveLength( 1 );
		expect( guide.quiz[ 0 ].answerHtml ).toContain( 'Apollo 11' );
		expect( guide.quiz[ 0 ].answerHtml ).not.toContain( 'nswer:' );
	} );
} );
