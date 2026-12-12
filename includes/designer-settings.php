<?php
defined( 'ABSPATH' ) || exit;

function caatc_designer_neutral_values( $component ) {
    switch ( $component ) {
        case 'popup':
            return array( 'background' => '#ffffff', 'text' => '#202124', 'accent' => '#30363c', 'radius' => 12, 'width' => 500 );
        case 'button':
            return array( 'background' => '#30363c', 'text' => '#ffffff', 'hover' => '#202428', 'radius' => 6, 'size' => 'medium' );
        case 'drawer':
            return array( 'background' => '#ffffff', 'text' => '#202124', 'accent' => '#30363c', 'radius' => 8, 'width' => 440 );
    }
    return array();
}

/** Validate complete component styles both on input and when reading stored options. */
function caatc_designer_clean_values( $component, $values ) {
    $defaults = caatc_designer_neutral_values( $component );
    if ( ! $defaults || ! is_array( $values ) ) return false;
    $clean = array();
    foreach ( $defaults as $key => $default ) {
        $value = $values[ $key ] ?? null;
        if ( is_int( $default ) ) {
            $min = $key === 'width' ? ( $component === 'popup' ? 320 : 280 ) : 0;
            $max = $key === 'width' ? ( $component === 'popup' ? 800 : 620 ) : 36;
            if ( ( ! is_int( $value ) && ! is_string( $value ) ) || ! preg_match( '/^\d{1,3}$/D', (string) $value ) ) return false;
            $value = (int) $value;
            if ( $value < $min || $value > $max ) return false;
        } elseif ( $key === 'size' ) {
            if ( ! in_array( $value, array( 'small', 'medium', 'large' ), true ) ) return false;
        } else {
            if ( ! is_string( $value ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $value ) ) return false;
            $value = strtolower( $value );
        }
        $clean[ $key ] = $value;
    }
    return $clean;
}

function caatc_designer_values( $component, $options ) {
    $key = 'designer_' . $component;
    if ( ! empty( $options[ $key ] ) ) return $options[ $key ];
    if ( ! empty( $options[ $key . '_draft' ] ) ) return $options[ $key . '_draft' ];
    $values = caatc_designer_neutral_values( $component );
    if ( 'popup' === $component ) {
        // The original editor also accepts shorthand colours and percentage widths.
        foreach ( array( 'background' => 'popup_bg_color', 'text' => 'popup_text_color', 'accent' => 'popup_button_color' ) as $field => $legacy ) {
            $color = $options[ $legacy ] ?? '';
            $color = is_string( $color ) ? sanitize_hex_color( $color ) : null;
            if ( $color ) {
                $values[ $field ] = strtolower( strlen( $color ) === 4 ? preg_replace( '/([0-9a-f])/i', '$1$1', $color ) : $color );
            }
        }
        if ( preg_match( '/^(\d{3})px$/D', (string) ( $options['popup_width'] ?? '' ), $match ) ) {
            $values['width'] = max( 320, min( 800, (int) $match[1] ) );
        }
    }
    return $values;
}

function caatc_designer_revision( $options ) {
    $state = array();
    foreach ( array( 'popup', 'button', 'drawer' ) as $component ) {
        $state[] = ! empty( $options[ 'designer_' . $component ] );
        $state[] = caatc_designer_values( $component, $options );
    }
    foreach ( array( 'popup_heading', 'popup_message', 'button_add_to_cart_text', 'single_button_design', 'cart_skin' ) as $key ) {
        $state[] = $options[ $key ];
    }
    return hash( 'sha256', wp_json_encode( $state ) );
}

function caatc_designer_form_changes( $input, $options ) {
    $changes = array();
    foreach ( array( 'popup', 'button', 'drawer' ) as $component ) {
        $key = 'designer_' . $component;
        $fields = array();
        foreach ( caatc_designer_neutral_values( $component ) as $field => $default ) {
            $fields[ $field ] = $input[ $key . '_' . $field ] ?? null;
        }
        $style = caatc_designer_clean_values( $component, $fields );
        $enabled = $input[ $key . '_enabled' ] ?? '0';
        if ( false === $style || ! in_array( $enabled, array( '0', '1' ), true ) ) {
            return new WP_Error( 'invalid_design', __( 'Check the colors, sizes and widths in the designer.', 'cart-tools-for-woocommerce' ) );
        }
        $changes[ $key ] = '1' === $enabled ? $style : array();
        // Remember a disabled custom style, so it can be turned on again later.
        if ( '0' === $enabled && ( ! empty( $options[ $key ] ) || $style !== caatc_designer_values( $component, $options ) ) ) {
            $changes[ $key . '_draft' ] = $style;
        } elseif ( '1' === $enabled ) {
            $changes[ $key . '_draft' ] = array();
        }
    }
    foreach ( array( 'popup_heading', 'popup_message', 'button_add_to_cart_text' ) as $key ) {
        if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) {
            return new WP_Error( 'incomplete_design', __( 'The form is incomplete. Reload the settings.', 'cart-tools-for-woocommerce' ) );
        }
        // Browsers serialize textarea line endings as CRLF on every submission.
        $submitted = str_replace( array( "\r\n", "\r" ), "\n", $input[ $key ] );
        $original = str_replace( array( "\r\n", "\r" ), "\n", (string) $options[ $key ] );
        if ( $submitted === $original ) continue;
        $changes[ $key ] = $key === 'popup_message' ? sanitize_textarea_field( $submitted ) : sanitize_text_field( $submitted );
    }
    return $changes;
}
