<?php
/**
 * Plugin Name:       HashNut Crypto for Easy Digital Downloads
 * Plugin URI:        https://hashnut.com/
 * Description:       Accept USDT and USDC in Easy Digital Downloads. Buyers pay on the HashNut payment page; the money goes straight to your own wallet.
 * Version:           0.1.1
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Requires Plugins:  easy-digital-downloads
 * Author:            HashNut
 * Author URI:        https://hashnut.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hashnut-crypto-for-edd
 *
 * @package HashNut_Crypto_For_EDD
 */

defined( 'ABSPATH' ) || exit;

define( 'HNEDD_VERSION', '0.1.1' );
define( 'HNEDD_FILE', __FILE__ );

require_once __DIR__ . '/includes/hashnut-common/load.php';
require_once __DIR__ . '/includes/class-hnedd-gateway.php';

add_action( 'plugins_loaded', array( 'HNEDD_Gateway', 'init' ) );
