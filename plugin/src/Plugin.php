<?php

namespace Goo1\Builder;

use Goo1\Builder\Updater\Updater;

final class Plugin {

	public static function boot(): void {
		( new Updater() )->register();
		( new Pages() )->register();
		( new Design() )->register();
		( new Parts() )->register();
		( new Blocks() )->register();
		( new Shop() )->register();
		( new Forms() )->register();
		( new Entries() )->register();
		( new Site() )->register();
		( new Editor() )->register();
		( new Bar() )->register();
		( new Start() )->register();
		( new Setup() )->register();
		( new Abilities() )->register();
		foreach ( Import\Importer::all() as $importer ) {
			$importer->register();
		}
		if ( is_admin() ) {
			( new Settings() )->register();
		}
	}
}
