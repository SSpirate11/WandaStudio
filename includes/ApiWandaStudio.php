<?php

namespace MediaWiki\Extension\WandaStudio;

use MediaWiki\Api\ApiBase;
use MediaWiki\Extension\Wanda\LLMClient;
use Wikimedia\ParamValidator\ParamValidator;

/**
 * Action API module: action=wandastudio (POST).
 * Uses ONLY server-configured Wanda LLM settings (no client-side overrides).
 */
class ApiWandaStudio extends ApiBase {
	public function execute() {
		$this->checkUserRightsAny( 'wanda-studio' );

		$params = $this->extractRequestParams();
		$mode = $params['mode'];
		if ( !in_array( $mode, StudioGenerator::ALLOWED_MODES, true ) ) {
			$this->dieWithError( 'Invalid studio mode.', 'invalidmode' );
		}

		// Prevent PHP default 30s/60s max_execution_time from killing long podcast synthesis.
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( $mode === 'audio' ? 180 : 120 );
		}

		$question = trim( (string)$params['question'] );
		if ( $mode === 'qa' && $question === '' ) {
			$this->dieWithError( 'Please enter a question for Wanda Studio.', 'emptyquestion' );
		}

		$rawPages = (string)$params['pages'];
		$pageList = preg_split( '/[\r\n|]+/', $rawPages ) ?: [];
		$category = trim( (string)$params['category'] );

		$collector = new StudioSourceCollector( $this->getContext() );
		$collected = $collector->collect( $pageList, $category );

		if ( empty( $collected['sources'] ) ) {
			$this->getResult()->addValue( null, 'ok', false );
			$this->getResult()->addValue( null, 'mode', $mode );
			$this->getResult()->addValue( null, 'text', 'No readable wiki pages were found for the selected sources.' );
			$this->getResult()->addValue( null, 'sources', [] );
			$this->getResult()->addValue( null, 'skipped', $collected['skipped'] );
			return;
		}

		$cfg = $this->getConfig();
		$provider = strtolower( (string)( $cfg->get( 'WandaLLMProvider' ) ?? 'ollama' ) );
		$defaultEndpoints = [
			'gemini' => 'https://generativelanguage.googleapis.com/v1',
			'openai' => 'https://api.openai.com/v1/chat/completions',
			'anthropic' => 'https://api.anthropic.com/v1/messages',
			'ollama' => 'http://ollama:11434/api/',
		];
		$defaultEndpoint = $defaultEndpoints[$provider] ?? 'http://ollama:11434/api/';
		$llmApiKey = (string)( $cfg->get( 'WandaLLMApiKey' ) ?? '' );
		$llm = new LLMClient(
			$provider,
			(string)( $cfg->get( 'WandaLLMModel' ) ?? '' ),
			$llmApiKey,
			(string)( $cfg->get( 'WandaLLMApiEndpoint' ) ?? $defaultEndpoint ),
			min( 90, max( 10, (int)( $cfg->get( 'WandaLLMTimeout' ) ?? 30 ) ) ),
			(string)( $cfg->get( 'HTTPProxy' ) ?? '' )
		);

		$ttsProvider = $cfg->has( 'WandaStudioTTSProvider' ) && $cfg->get( 'WandaStudioTTSProvider' )
			? strtolower( (string)$cfg->get( 'WandaStudioTTSProvider' ) )
			: $provider;
		$ttsApiKey = $cfg->has( 'WandaStudioTTSApiKey' ) && $cfg->get( 'WandaStudioTTSApiKey' )
			? (string)$cfg->get( 'WandaStudioTTSApiKey' )
			: $llmApiKey;
		$defaultTtsModel = $ttsProvider === 'openai' ? 'tts-1' : 'gemini-2.5-flash-preview-tts';
		$ttsModel = $cfg->has( 'WandaStudioTTSModel' ) && $cfg->get( 'WandaStudioTTSModel' )
			? (string)$cfg->get( 'WandaStudioTTSModel' )
			: $defaultTtsModel;

		$generator = new StudioGenerator(
			$llm,
			4096,
			$ttsProvider,
			$ttsApiKey,
			$ttsModel
		);
		// Parse optional bounded conversation history (last 6 turns, max 4000 chars) for multi-turn Q&A.
		$historyBlock = '';
		$rawHistory = trim( (string)$params['history'] );
		if ( $mode === 'qa' && $rawHistory !== '' ) {
			$decoded = json_decode( $rawHistory, true );
			if ( is_array( $decoded ) ) {
				$turns = array_slice( $decoded, -6 );
				$lines = [];
				$chars = 0;
				foreach ( $turns as $t ) {
					if ( !is_array( $t ) || empty( $t['text'] ) ) {
						continue;
					}
					$role = ( ( $t['role'] ?? '' ) === 'user' ) ? 'User' : 'Assistant';
					$snippet = trim( mb_substr( (string)$t['text'], 0, 700, 'UTF-8' ) );
					if ( $snippet === '' ) {
						continue;
					}
					$line = "{$role}: {$snippet}";
					if ( $chars + mb_strlen( $line, 'UTF-8' ) > 4000 ) {
						break;
					}
					$lines[] = $line;
					$chars += mb_strlen( $line, 'UTF-8' );
				}
				$historyBlock = implode( "\n", $lines );
			}
		}

		$output = $generator->generate(
			$mode,
			$collected['sources'],
			$question,
			trim( (string)$params['focus'] ),
			(string)$params['audioformat'],
			$historyBlock
		);

		$publicSources = array_map( static function ( array $src ) {
			return [
				'title' => $src['title'],
				'href' => $src['href'],
				'excerpt' => $src['excerpt'] ?? '',
			];
		}, $collected['sources'] );

		$result = $this->getResult();
		$result->addValue( null, 'ok', (bool)$output['ok'] );
		$result->addValue( null, 'mode', $output['mode'] );
		$result->addValue( null, 'text', $output['text'] );
		$result->addValue( null, 'sources', $publicSources );
		$result->addValue( null, 'skipped', $collected['skipped'] );
		$result->addValue( null, 'truncated', $collected['truncated'] );

		if ( isset( $output['mindmap'] ) ) {
			$result->addValue( null, 'mindmap', $output['mindmap'] );
		}
		if ( isset( $output['script'] ) ) {
			$result->addValue( null, 'script', $output['script'] );
		}
		if ( isset( $output['audio'] ) ) {
			$result->addValue( null, 'audio', $output['audio'] );
		}
	}

	/** @inheritDoc */
	public function mustBePosted() {
		return true;
	}

	/** @inheritDoc */
	public function getAllowedParams() {
		return [
			'mode' => [
				ParamValidator::PARAM_TYPE => StudioGenerator::ALLOWED_MODES,
				ParamValidator::PARAM_DEFAULT => 'briefing',
				ParamValidator::PARAM_REQUIRED => true,
			],
			'pages' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'category' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'question' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'focus' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
			'audioformat' => [
				ParamValidator::PARAM_TYPE => [ 'deep_dive', 'brief', 'debate' ],
				ParamValidator::PARAM_DEFAULT => 'deep_dive',
			],
			'history' => [
				ParamValidator::PARAM_TYPE => 'string',
				ParamValidator::PARAM_DEFAULT => '',
			],
		];
	}
}
