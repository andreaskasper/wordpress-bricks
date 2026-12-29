<?php

namespace Goo1\Builder;

use Goo1\Builder\Updater\Updater;

final class Plugin {

	public static function boot(): void {
		( new Updater() )->register();
		if ( is_admin() ) {
			( new Settings() )->register();
		}
	}
}
