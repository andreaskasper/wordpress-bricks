<?php

namespace Goo1\Builder\Import;

use Goo1\Builder\Design;

/**
 * Another builder whose pages can be imported: where it keeps them and how to switch it off for one page.
 *
 * @phpstan-import-type Site from Converter
 * @phpstan-import-type Result from Converter
 */
abstract class Source {

	/** Short name for addresses. */
	abstract public function key(): string;

	/** Name people know. */
	abstract public function name(): string;

	/** Post type of its templates. */
	abstract public function templates(): string;

	/** Name of the setting that says that colors and fonts were taken over. */
	abstract protected function option(): string;

	/** On a page that was switched over: what is needed to go back. */
	abstract public function backup(): string;

	/** @return list<string> Post meta that tells that a page was made with it. */
	abstract protected function marks(): array;

	/** @return array<mixed> What finds its pages, for WP_Query. */
	abstract public function query(): array;

	/** @return array<mixed>|null The elements of a page. */
	abstract public function data( int $id ): ?array;

	/** Kind of a template, empty for a page. */
	abstract public function kind( int $id ): string;

	/** Name of the page template that fits. */
	abstract public function template( int $id ): string;

	/**
	 * @param array<mixed> $data
	 * @param Site         $site
	 * @return Result
	 */
	abstract public function convert( int $id, array $data, array $site ): array;

	/** Styles of the classes and fonts that this content uses, as JSON. */
	abstract public function styles( string $json ): string;

	/** @return array<string, mixed> What release() changes. */
	abstract public function state( int $id ): array;

	/**
	 * Lets go of a page, so that WordPress shows its content.
	 *
	 * @param positive-int $id
	 */
	abstract public function release( int $id ): void;

	/**
	 * @param positive-int         $id
	 * @param array<string, mixed> $state
	 */
	abstract public function restore( int $id, array $state ): void;

	/**
	 * @param array<string, mixed> $design
	 * @return array<string, mixed>
	 */
	abstract protected function add_to( array $design, bool $fresh ): array;

	/** What is remembered after the design was taken over. */
	protected function remember(): mixed {
		return '1';
	}

	public function available(): bool {
		global $wpdb;
		$marks = [ ...$this->marks(), $this->backup() ];
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM $wpdb->postmeta WHERE meta_key IN (" . implode( ',', array_fill( 0, count( $marks ), '%s' ) ) . ') LIMIT 1', $marks ) ); // phpcs:ignore -- only placeholders
	}

	public function has_design(): bool {
		return (bool) get_option( $this->option() );
	}

	/** Colors, fonts and classes are taken over once. Later pages do not change them again. */
	public function design( bool $again = false ): bool|\WP_Error {
		if ( ! $again && $this->has_design() ) {
			return true;
		}
		$saved = Design::save( $this->add_to( Design::get(), ! $this->has_design() && false === get_option( Design::OPTION ) ) );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		update_option( $this->option(), $this->remember(), false );
		return true;
	}
}
