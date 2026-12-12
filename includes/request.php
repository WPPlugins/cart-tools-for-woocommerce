<?php
defined( 'ABSPATH' ) || exit;

function caatc_is_post_request() {
    return isset( $_SERVER['REQUEST_METHOD'] ) && 'post' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
}

/** Read machine values without converting malformed input into a valid item, quantity or option. */
function caatc_post_token( $key, $default = '' ) {
    // The calling endpoint decides whether it requires a nonce. Public catalog lookups are read-only.
    if ( ! isset( $_POST[ $key ] ) ) return $default; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ( ! is_string( $_POST[ $key ] ) ) return ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $token = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rejected unless the entire token matches below.
    return preg_match( '/\A[A-Za-z0-9_.+\-]+\z/', $token ) ? $token : '';
}

function caatc_post_integer( $key, $minimum, $default = '' ) {
    return filter_var( caatc_post_token( $key, $default ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => $minimum ) ) );
}
