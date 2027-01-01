<?php

namespace MediaWiki\Extension\WandaStudio\Specials;

use MediaWiki\MediaWikiServices;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\Title\Title;

class SpecialWandaStudio extends SpecialPage {
	public function __construct() {
		parent::__construct( 'WandaStudio', 'wanda-studio' );
	}

	/**
	 * @inheritDoc
	 */
	public function execute( $subPage ) {
		$this->setHeaders();
		$this->checkPermissions();
		$out = $this->getOutput();
		$out->setPageTitleMsg( $this->msg( 'wandastudio-title' ) );

		// Provide up to 20 sample Main namespace page titles for quick one-click selection.
		$dbr = MediaWikiServices::getInstance()->getConnectionProvider()->getReplicaDatabase();
		$res = $dbr->newSelectQueryBuilder()
			->select( [ 'page_title' ] )
			->from( 'page' )
			->where( [ 'page_namespace' => NS_MAIN, 'page_is_redirect' => 0 ] )
			->orderBy( 'page_touched', 'DESC' )
			->limit( 20 )
			->caller( __METHOD__ )
			->fetchResultSet();

		$permMgr = MediaWikiServices::getInstance()->getPermissionManager();
		$user = $this->getUser();
		$suggestedPages = [];
		foreach ( $res as $row ) {
			$title = Title::makeTitleSafe( NS_MAIN, $row->page_title );
			if ( $title && $permMgr->userCan( 'read', $user, $title ) ) {
				$suggestedPages[] = $title->getPrefixedText();
			}
		}

		$out->addJsConfigVars( 'wgWandaStudioSuggestedPages', $suggestedPages );
		$out->addModules( [ 'ext.wandastudio' ] );
		$out->addHTML( '<div id="wanda-studio-root"></div>' );
	}
}
