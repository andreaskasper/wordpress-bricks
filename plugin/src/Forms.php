<?php

namespace Goo1\Builder;

/**
 * Receives forms, stores them and sends them by email. A form is posted to the page it is on, so it needs
 * no script and no address of its own. What the form asks for is read from the stored page,
 * never from the request.
 */
final class Forms {

	private const TRAP    = 'gwb_more';
	private const SECONDS = 2;
	private const LIMIT   = 20;

	/** @var list<int> posts whose content is being printed, the innermost one last */
	private array $posts = [];
	private static int $next = 0;

	/** @var array{form: string, message: string}|null answer for browsers without scripts */
	private ?array $answer = null;

	public function register(): void {
		add_action( 'init', [ $this, 'types' ] );
		add_action( 'template_redirect', [ $this, 'receive' ], 0 );
		add_filter( 'pre_render_block', [ $this, 'enter' ], 1000, 2 );
		add_filter( 'render_block_gwb/page', [ $this, 'leave' ] );
	}

	/** The next page block belongs to this section, not to the current post. */
	public static function section( int $id ): void {
		self::$next = $id;
	}

	/**
	 * @param string|null          $html
	 * @param array<string, mixed> $block
	 */
	public function enter( mixed $html, array $block ): mixed {
		if ( null === $html && 'gwb/page' === $block['blockName'] ) {
			$this->posts[] = self::$next ?: (int) get_the_ID();
			self::$next    = 0;
		}
		return $html;
	}

	public function leave( string $html ): string {
		array_pop( $this->posts );
		return $html;
	}

	public function types(): void {
		register_block_type( 'gwb/form', [
			'api_version'     => 3,
			'attributes'      => [ 'form' => [ 'type' => 'string', 'default' => '' ] ],
			'supports'        => [ 'inserter' => false, 'className' => false ],
			'render_callback' => fn( array $attributes ): string => $this->fields( $attributes['form'] ),
		] );
	}

	/** What a form needs besides its visible fields. */
	private function fields( string $form ): string {
		$post = end( $this->posts );
		if ( ! $post ) {
			return '<p class="gp-status" role="status"></p>';
		}
		$name    = "$post.$form";
		$time    = (string) time();
		$sent    = $name === ( $_GET['gwb_sent'] ?? '' );
		$message = $sent ? $this->thanks( $this->find( $name )['props'] ?? [] ) : ( $name === ( $this->answer['form'] ?? '' ) ? $this->answer['message'] ?? '' : '' );
		return '<input type="hidden" name="gwb_form" value="' . esc_attr( $name ) . '"><input type="hidden" name="gwb_time" value="' . esc_attr( "$time." . self::sign( "$name.$time" ) ) . '">'
			. '<label class="gp-trap" aria-hidden="true">' . esc_html__( 'Leave this empty', 'goo1-builder' ) . '<input name="' . self::TRAP . '" tabindex="-1" autocomplete="off"></label>'
			. '<p class="gp-status" role="status" id="gwb-' . esc_attr( $form ) . '">' . esc_html( $message ) . '</p>';
	}

	private static function sign( string $text ): string {
		return substr( wp_hash( "gwb_form $text" ), 0, 20 );
	}

	/** @param array<string, mixed> $props */
	private function thanks( array $props ): string {
		$own = Fields::text( (string) ( $props['thanks'] ?? '' ) );
		return '' !== $own ? $own : __( 'Thank you. Your message has been sent.', 'goo1-builder' );
	}

	/**
	 * The stored form, if the visitor may see the page it is on.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find( string $name ): ?array {
		if ( ! preg_match( '/^([1-9][0-9]{0,18})\.([a-z0-9]{6})$/D', $name, $m ) ) {
			return null;
		}
		$post = get_post( (int) $m[1] );
		if ( ! $post ) {
			return null;
		}
		$public = Parts::TYPE === $post->post_type ? 'publish' === $post->post_status : is_post_publicly_viewable( $post );
		if ( ( ! $public && ! current_user_can( 'read_post', $post->ID ) ) || post_password_required( $post ) ) {
			return null;
		}
		return self::search( ( new Pages() )->root( $post->ID ), $m[2] );
	}

	/**
	 * @param array<int, array<string, mixed>> $nodes
	 * @return array<string, mixed>|null
	 */
	private static function search( array $nodes, string $id ): ?array {
		foreach ( $nodes as $node ) {
			if ( $id === $node['id'] ) {
				return 'form' === $node['type'] ? $node : null;
			}
			$hit = self::search( $node['children'] ?? [], $id );
			if ( $hit ) {
				return $hit;
			}
		}
		return null;
	}

	/* ---------- receiving ---------- */

	public function receive(): void {
		$name = $_POST['gwb_form'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification -- open to visitors
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! is_string( $name ) ) {
			return;
		}
		nocache_headers();
		$form             = $this->find( $name );
		$result           = $form ? $this->handle( $name, $form, wp_unslash( $_POST ) ) : [ 'code' => 410, 'message' => __( 'This form has changed. Please reload the page.', 'goo1-builder' ) ];
		$code             = $result['code'];
		$result['ok']     = 200 === $code;
		unset( $result['code'] );
		if ( str_contains( (string) ( $_SERVER['HTTP_ACCEPT'] ?? '' ), 'application/json' ) ) {
			wp_send_json( $result, $code );
		}
		if ( $result['ok'] ) {
			$node = explode( '.', $name )[1];
			// The address comes from the stored page and may lead to another website.
			wp_redirect( $result['next'] ?? add_query_arg( 'gwb_sent', $name, remove_query_arg( 'gwb_sent' ) ) . "#gwb-$node", 303 ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
		status_header( $code );
		$this->answer = [ 'form' => $name, 'message' => $result['message'] ];
	}

	/**
	 * @param array<string, mixed> $form
	 * @param array<mixed>         $given
	 * @return array{code: int, message: string, fields?: list<string>, next?: string}
	 */
	private function handle( string $name, array $form, array $given ): array {
		$ip    = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$count = 'gwb_form_' . substr( wp_hash( "$name $ip" ), 0, 20 );
		$sent  = (int) get_transient( $count );
		if ( $sent >= self::LIMIT ) {
			return [ 'code' => 429, 'message' => __( 'Too many messages. Please try again in a few minutes.', 'goo1-builder' ) ];
		}
		$props = $form['props'];
		[ $answers, $wrong ] = $this->answers( $props['fields'] ?? Elements::get()->find( 'form' )['props']['fields']['default'] ?? [], $given );
		if ( $wrong ) {
			return [ 'code' => 422, 'message' => sprintf( /* translators: %s: names of form fields */ __( 'Please check: %s', 'goo1-builder' ), implode( ', ', $wrong ) ), 'fields' => array_keys( $wrong ) ];
		}
		if ( $this->is_spam( $name, $given, $answers, $ip ) ) {
			return [ 'code' => 403, 'message' => __( 'Your message looks like spam and was not sent. Please wait a moment and try again.', 'goo1-builder' ) ];
		}
		set_transient( $count, $sent + 1, 10 * MINUTE_IN_SECONDS );
		$page  = sanitize_url( home_url( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '/' ), PHP_URL_PATH ) ) );
		$entry = '1' === ( $props['store'] ?? '1' ) ? Entries::store( $name, $page, $answers ) : 0;
		$mail  = $this->send( $props, $answers, $page );
		if ( $entry && $mail ) {
			Entries::mailed( $entry );
		}
		// A stored message has arrived, even when the email has not. The list of entries says so.
		if ( ! $entry && ! $mail ) {
			return [ 'code' => 500, 'message' => __( 'Your message could not be sent. Please contact us another way.', 'goo1-builder' ) ];
		}
		/** A form was sent. Answers come as a list of key, label, type and value. */
		do_action( 'gwb_form_sent', $answers, $name, $props );
		$result = [ 'code' => 200, 'message' => $this->thanks( $props ) ];
		$next   = esc_url_raw( Fields::text( (string) ( $props['next'] ?? '' ) ) );
		return '' !== $next ? $result + [ 'next' => $next ] : $result;
	}

	/**
	 * Takes the answers to the stored fields and nothing else.
	 *
	 * @param array<mixed> $fields
	 * @param array<mixed> $given
	 * @return array{list<array{key: string, label: string, type: string, value: string}>, array<string, string>} answers, and labels of wrong fields by key
	 */
	private function answers( array $fields, array $given ): array {
		$answers = [];
		$wrong   = [];
		foreach ( $fields as $field ) {
			$field  += [ 'key' => '', 'label' => '', 'type' => 'text', 'options' => '', 'required' => '' ];
			$key     = $field['key'];
			$value   = $given[ $key ] ?? '';
			$options = array_filter( explode( "\n", $field['options'] ), fn( $line ) => '' !== $line );
			if ( 'multiple-choice' === $field['type'] ) {
				$value = array_values( array_intersect( $options, is_array( $value ) ? array_filter( $value, 'is_string' ) : [] ) );
				$value = implode( ', ', $value );
			}
			$value = is_string( $value ) ? trim( (string) preg_replace( '/[\x00-\x08\x0b-\x1f\x7f]/', '', mb_scrub( $value, 'UTF-8' ) ) ) : '';
			if ( 'long-text' !== $field['type'] ) {
				$value = str_replace( "\n", ' ', $value );
			}
			$ok = '' === $value ? '1' !== $field['required'] : match ( $field['type'] ) {
				'email'                     => false !== is_email( $value ),
				'number'                    => is_numeric( $value ),
				'date'                      => 1 === preg_match( '/^\d{4,6}-\d\d-\d\d$/D', $value ),
				'address'                   => 1 === preg_match( '~^https?://[^\s]+$~iD', $value ),
				'dropdown', 'single-choice' => in_array( $value, array_map( 'trim', $options ), true ),
				'consent'                   => '1' === $value,
				'long-text'                 => mb_strlen( $value ) <= 10000,
				default                     => mb_strlen( $value ) <= 1000,
			};
			if ( ! $ok ) {
				$wrong[ $key ] = '' !== $field['label'] ? $field['label'] : $key;
			}
			$answers[] = [ 'key' => $key, 'label' => $field['label'], 'type' => $field['type'], 'value' => $value ];
		}
		return [ $answers, $wrong ];
	}

	/**
	 * @param array<mixed>                                                               $given
	 * @param list<array{key: string, label: string, type: string, value: string}> $answers
	 */
	private function is_spam( string $name, array $given, array $answers, string $ip ): bool {
		[ $time, $sign ] = explode( '.', is_string( $given['gwb_time'] ?? null ) ? $given['gwb_time'] : '' ) + [ '', '' ];
		$spam            = '' !== ( $given[ self::TRAP ] ?? '' ) || ! hash_equals( self::sign( "$name.$time" ), $sign ) || time() - (int) $time < self::SECONDS;
		if ( ! $spam ) {
			$of   = fn( string $type ): string => implode( "\n", array_column( array_filter( $answers, fn( $answer ) => $type === $answer['type'] ), 'value' ) );
			$spam = wp_check_comment_disallowed_list( $of( 'text' ), $of( 'email' ), $of( 'address' ), implode( "\n", array_column( $answers, 'value' ) ), $ip, (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
		}
		/** Whether a message is spam. A place for other checks, for example a captcha. */
		return (bool) apply_filters( 'gwb_form_spam', $spam, $answers, $given );
	}

	/**
	 * @param array<string, mixed>                                                 $props
	 * @param list<array{key: string, label: string, type: string, value: string}> $answers
	 */
	private function send( array $props, array $answers, string $page ): bool {
		$lines = [];
		$reply = '';
		foreach ( $answers as $answer ) {
			$value   = Entries::text( $answer );
			$lines[] = $answer['label'] . ':' . ( str_contains( $value, "\n" ) ? "\n" : ' ' ) . $value;
			if ( '' === $reply && 'email' === $answer['type'] ) {
				$reply = sanitize_email( $value );
			}
		}
		$site    = html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5 );
		$subject = Fields::text( (string) ( $props['subject'] ?? '' ) );
		$mail    = [
			'to'      => preg_split( '/, ?/', (string) ( $props['to'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY ) ?: [ (string) get_option( 'admin_email' ) ],
			/* translators: %s: name of the website */
			'subject' => str_replace( [ "\r", "\n" ], ' ', '' !== $subject ? $subject : sprintf( __( 'New message from %s', 'goo1-builder' ), $site ) ),
			'message' => implode( "\n\n", $lines ) . "\n\n-- \n$page",
			'headers' => '' !== $reply ? [ "Reply-To: $reply" ] : [],
		];
		/** Changes the email before it is sent. */
		$mail = apply_filters( 'gwb_form_mail', $mail, $answers, $props );
		return wp_mail( $mail['to'], $mail['subject'], $mail['message'], $mail['headers'] );
	}
}
