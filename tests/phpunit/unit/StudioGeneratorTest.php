<?php

namespace MediaWiki\Extension\WandaStudio\Tests\Unit;

use MediaWiki\Extension\WandaStudio\StudioGenerator;
use MediaWikiUnitTestCase;
use ReflectionMethod;

/**
 * @covers \MediaWiki\Extension\WandaStudio\StudioGenerator
 */
class StudioGeneratorTest extends MediaWikiUnitTestCase {

	public function testWrapPcmAsWavProducesValidRiffHeader(): void {
		$method = new ReflectionMethod( StudioGenerator::class, 'wrapPcmAsWav' );
		$method->setAccessible( true );

		$pcm = str_repeat( "\x00\x01", 2400 );
		$wav = $method->invoke( null, $pcm, 24000, 1, 16 );

		$this->assertSame( 'RIFF', substr( $wav, 0, 4 ) );
		$this->assertSame( 'WAVE', substr( $wav, 8, 4 ) );
		$this->assertSame( 44 + strlen( $pcm ), strlen( $wav ) );
	}
}
