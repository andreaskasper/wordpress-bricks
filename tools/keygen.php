<?php
/**
 * Creates the key pair for signing releases.
 *
 * The secret key goes to stdout and nowhere else, so it can be piped straight into
 * GitHub. The public key goes to stderr and belongs into Updater::KEYS.
 *
 *   php tools/keygen.php | gh secret set GWB_SIGNING_KEY --repo andreaskasper/wordpress-bricks
 */
$pair = sodium_crypto_sign_keypair();
fwrite( STDERR, 'Public key: ' . base64_encode( sodium_crypto_sign_publickey( $pair ) ) . "\n" );
echo base64_encode( sodium_crypto_sign_secretkey( $pair ) );
