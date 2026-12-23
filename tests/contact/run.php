<?php
/* Run: php tests/contact/run.php — stubs WordPress, no database. */
define( 'ABSPATH', __DIR__ );
$META = [ 1 => [ '_ic_phone' => '0400 000 001', '_ic_whatsapp' => '0400 000 002', '_ic_email' => 'seller@example.com', '_ic_seller_type' => 'Private' ], 2 => [ '_ic_seller_type' => 'Dealer' ], 3 => [ '_ic_phone' => '0400 000 003', '_ic_email' => 'draft@example.com' ] ];
$CAN = false;
class Halt extends Exception { public $d; function __construct( $d ) { $this->d = $d; } }
function absint( $v ) { return abs( (int) $v ); }
function add_action() {} function add_filter() {} function nocache_headers() {}
function get_post_type( $id ) { return isset( $GLOBALS['META'][$id] ) ? 'vehicle' : false; }
function get_post_status( $id ) { return $id === 3 ? 'draft' : 'publish'; }
function get_post_meta( $id, $k, $s ) { return isset( $GLOBALS['META'][$id][$k] ) ? $GLOBALS['META'][$id][$k] : ''; }
function get_option( $k ) { return 'imani@example.com'; }
function sanitize_email( $e ) { return $e; }
function get_the_title( $id ) { return 'Car &#038; ' . $id; }
function get_permalink( $id ) { return "https://x.test/c/$id/"; }
function home_url( $p ) { return "https://x.test$p"; }
function admin_url( $p ) { return "https://x.test/wp-admin/$p"; }
function add_query_arg( $a, $u ) { return $u . '?' . http_build_query( $a ); }
function esc_attr( $s ) { return htmlspecialchars( $s ); } function esc_url( $s ) { return $s; }
function esc_html_e( $s, $d ) { echo htmlspecialchars( $s ); }
function current_user_can() { return $GLOBALS['CAN']; }
function wp_send_json_success( $d ) { throw new Halt( [ 'ok' => true ] + $d ); }
function wp_send_json_error( $d ) { throw new Halt( [ 'ok' => false ] + $d ); }
function wp_redirect( $u ) { throw new Halt( $u ); } function wp_safe_redirect( $u ) { throw new Halt( $u ); }
class Resp { public $d; function __construct( $d ) { $this->d = $d; } function get_data() { return $this->d; } function set_data( $d ) { $this->d = $d; } }
require __DIR__ . '/../../inc/contact.php';
$fail = 0;
function ok( $n, $c ) { global $fail; if ( ! $c ) $fail++; echo ( $c ? 'ok   ' : 'FAIL ' ) . $n . "\n"; }
function run( $f ) { try { $f(); } catch ( Halt $h ) { return $h->d; } return null; }
function html( $id ) { ob_start(); ic_render_contact_buttons( $id ); return ob_get_clean(); }
ok( 'AU mobile to wa digits', ic_wa_digits( '0400 000 002' ) === '61400000002' );
ok( '+61 kept', ic_wa_digits( '+61 400 000 002' ) === '61400000002' );
ok( 'junk rejected', ic_wa_digits( 'call me' ) === '' );
$h = html( 1 );
ok( 'both buttons + private note', strpos( $h, 'WhatsApp seller' ) && strpos( $h, 'Show number' ) && strpos( $h, 'Private seller' ) );
ok( 'no number in page source', ! preg_match( '/400\s?000/', $h ) );
$h = html( 2 );
ok( 'no details: no buttons, no note', ! preg_match( '/WhatsApp|Show number|Private/', $h ) );
$_POST['car_id'] = 1; ok( 'reveal returns phone', run( 'ic_ajax_show_number' )['tel'] === '0400000001' );
$_POST['car_id'] = 3; ok( 'draft car never reveals', run( 'ic_ajax_show_number' )['ok'] === false );
$_GET['car_id'] = 1; $u = run( 'ic_ajax_whatsapp' );
ok( 'whatsapp redirect, title decoded', strpos( $u, 'https://wa.me/61400000002?text=' ) === 0 && strpos( rawurldecode( $u ), 'Car & 1' ) );
$_GET['car_id'] = 2; ok( 'no whatsapp: back to listing', run( 'ic_ajax_whatsapp' ) === 'https://x.test/c/2/' );
$m = ic_enquiry_mail_args( 1, 'b@example.com' );
ok( 'seller gets it, Imani copied, reply to buyer', $m['to'] === 'seller@example.com' && $m['headers'] === [ 'Reply-To: b@example.com', 'Cc: imani@example.com' ] );
ok( 'no seller email: Imani only', ic_enquiry_mail_args( 2, 'b@example.com' ) === [ 'to' => 'imani@example.com', 'headers' => [ 'Reply-To: b@example.com' ] ] );
ok( 'draft car falls back to Imani', ic_enquiry_mail_args( 3, 'b@example.com' )['to'] === 'imani@example.com' );
$p = (object) [ 'ID' => 1 ]; $meta = [ 'meta' => $META[1] ];
ok( 'REST hides contact from public', array_keys( ic_hide_seller_contact_in_rest( new Resp( $meta ), $p )->d['meta'] ) === [ '_ic_seller_type' ] );
$CAN = true; ok( 'REST shows contact to editor', count( ic_hide_seller_contact_in_rest( new Resp( $meta ), $p )->d['meta'] ) === 4 );
echo $fail ? "\n$fail FAILED\n" : "\nall passed\n"; exit( $fail ? 1 : 0 );
