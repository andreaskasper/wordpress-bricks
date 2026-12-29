<?php

namespace Goo1\Builder;

use Goo1\Builder\Updater\Updater;

final class Plugin {

	public static function boot(): void {
		( new Updater() )->register();
		( new Pages() )->register();
		( new Design() )->register();
		( new Parts() )->register();
		( new Editor() )->register();
		if ( is_admin() ) {
			( new Settings() )->register();
		}
	}
}
