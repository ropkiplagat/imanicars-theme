<?php
/**
 * Listing contact block: WhatsApp, tracked "Show number", enquiry to the seller.
 *
 * Seller details live in post meta only (_ic_phone, _ic_whatsapp, _ic_email).
 * This repo is public, so never write a seller's number or email in code.
 */

defined( 'ABSPATH' ) || exit;

/** AU-friendly number to wa.me digits: "0400 000 000" => "61400000000". '' if unusable. */
function ic_wa_digits( $number ) {
    $digits = preg_replace( '/\D/', '', (string) $number );
    if ( strpos( $digits, '00' ) === 0 ) {
        $digits = substr( $digits, 2 );
    } elseif ( strpos( $digits, '0' ) === 0 ) {
        $digits = '61' . substr( $digits, 1 );
    }
    return ( strlen( $digits ) >= 8 && strlen( $digits ) <= 15 ) ? $digits : '';
}

function ic_is_private_seller( $post_id ) {
    return stripos( (string) get_post_meta( $post_id, '_ic_seller_type', true ), 'private' ) === 0;
}

/** The requested car, only if it is a published vehicle. 0 otherwise. */
function ic_contact_car_id( $raw ) {
    $id = absint( $raw );
    return ( $id && get_post_type( $id ) === 'vehicle' && get_post_status( $id ) === 'publish' ) ? $id : 0;
}

/** Buttons for the price card. Numbers are deliberately not in the page source. */
function ic_render_contact_buttons( $post_id ) {
    $has_wa    = ic_wa_digits( get_post_meta( $post_id, '_ic_whatsapp', true ) ) !== '';
    $has_phone = trim( (string) get_post_meta( $post_id, '_ic_phone', true ) ) !== '';
    $ajax      = admin_url( 'admin-ajax.php' );
    ?>
    <div class="ic-contact" data-car-id="<?php echo esc_attr( $post_id ); ?>" data-car-title="<?php echo esc_attr( get_the_title( $post_id ) ); ?>">
      <?php if ( $has_wa ) : ?>
      <a class="btn btn-full ic-contact__wa" target="_blank" rel="nofollow noopener"
         href="<?php echo esc_url( add_query_arg( [ 'action' => 'ic_whatsapp', 'car_id' => $post_id ], $ajax ) ); ?>">
        <?php esc_html_e( 'WhatsApp seller', 'imanicars' ); ?>
      </a>
      <?php endif; ?>
      <?php if ( $has_phone ) : ?>
      <button type="button" class="btn btn-dark btn-full ic-contact__reveal"><?php esc_html_e( 'Show number', 'imanicars' ); ?></button>
      <p class="ic-contact__error" role="alert" hidden></p>
      <?php endif; ?>
      <?php if ( ic_is_private_seller( $post_id ) ) : ?>
      <p class="ic-contact__note"><?php esc_html_e( 'Private seller. Imani Cars advertises this car for the owner; price and inspection are arranged directly with them.', 'imanicars' ); ?></p>
      <?php endif; ?>
    </div>
    <?php
}

/* Read-only endpoints: no nonce, because listing pages are cached. */
function ic_ajax_show_number() {
    nocache_headers();
    $id    = ic_contact_car_id( isset( $_POST['car_id'] ) ? $_POST['car_id'] : 0 );
    $phone = $id ? trim( (string) get_post_meta( $id, '_ic_phone', true ) ) : '';
    if ( $phone === '' ) {
        wp_send_json_error( [ 'message' => 'Number not available. Please use the enquiry form.' ] );
    }
    wp_send_json_success( [ 'phone' => $phone, 'tel' => preg_replace( '/[^0-9+]/', '', $phone ) ] );
}
add_action( 'wp_ajax_ic_show_number',        'ic_ajax_show_number' );
add_action( 'wp_ajax_nopriv_ic_show_number', 'ic_ajax_show_number' );

function ic_ajax_whatsapp() {
    nocache_headers();
    $id     = ic_contact_car_id( isset( $_GET['car_id'] ) ? $_GET['car_id'] : 0 );
    $digits = $id ? ic_wa_digits( get_post_meta( $id, '_ic_whatsapp', true ) ) : '';
    if ( $digits === '' ) {
        wp_safe_redirect( $id ? get_permalink( $id ) : home_url( '/cars/' ) );
        exit;
    }
    $title = html_entity_decode( get_the_title( $id ), ENT_QUOTES, 'UTF-8' );
    $text  = 'Hi, I saw your ' . $title . ' on Imani Cars. Is it still available? ' . get_permalink( $id );
    wp_redirect( 'https://wa.me/' . $digits . '?text=' . rawurlencode( $text ) );
    exit;
}
add_action( 'wp_ajax_ic_whatsapp',        'ic_ajax_whatsapp' );
add_action( 'wp_ajax_nopriv_ic_whatsapp', 'ic_ajax_whatsapp' );

/* Cached pages can carry an expired nonce, which would reject a real lead.
   The form asks for a fresh one just before it submits. */
function ic_ajax_fresh_nonce() {
    nocache_headers();
    wp_send_json_success( [ 'nonce' => wp_create_nonce( 'ic_nonce' ) ] );
}
add_action( 'wp_ajax_ic_fresh_nonce',        'ic_ajax_fresh_nonce' );
add_action( 'wp_ajax_nopriv_ic_fresh_nonce', 'ic_ajax_fresh_nonce' );

/** Enquiry goes to the seller with a copy to Imani Cars; replies go to the buyer. */
function ic_enquiry_mail_args( $car_id, $buyer_email ) {
    $imani   = get_option( 'admin_email' );
    $car_id  = ic_contact_car_id( $car_id );
    $seller  = $car_id ? sanitize_email( get_post_meta( $car_id, '_ic_email', true ) ) : '';
    $headers = [ 'Reply-To: ' . $buyer_email ];
    if ( $seller && strcasecmp( $seller, $imani ) !== 0 ) {
        $headers[] = 'Cc: ' . $imani;
        return [ 'to' => $seller, 'headers' => $headers ];
    }
    return [ 'to' => $imani, 'headers' => $headers ];
}

/* Vehicle meta is show_in_rest, so without this anyone could read every
   seller's phone and email at /wp-json/wp/v2/vehicle. */
function ic_hide_seller_contact_in_rest( $response, $post ) {
    if ( current_user_can( 'edit_post', $post->ID ) ) {
        return $response;
    }
    $data = $response->get_data();
    if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
        unset( $data['meta']['_ic_phone'], $data['meta']['_ic_whatsapp'], $data['meta']['_ic_email'] );
        $response->set_data( $data );
    }
    return $response;
}
add_filter( 'rest_prepare_vehicle', 'ic_hide_seller_contact_in_rest', 10, 2 );
