<?php

/**
 * Plugin Name: ZoloBlocks
 * Plugin URI: https://zoloblocks.com/
 * Version: 2.8.10
 * Author: BdThemes
 * Author URI: https://bdthemes.com/
 * Text Domain: zoloblocks
 * Description: A collection of custom blocks for the WordPress block editor to help you design pages with ease.
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 */

if ( !defined( 'ABSPATH' ) ) {
    exit;
}

// BdThemes deals biggopti, shared by all BdThemes plugins (shown once).
if ( is_admin() ) {
	require_once __DIR__ . '/includes/bdthemes-deals-biggopti.php';
}

require_once __DIR__ . '/vendor/autoload.php';

use Zolo\Admin\Notice;
use Zolo\Classes\Maintenance;

/**
 * Final Class for ZOLO Blocks
 */
final class ZoloBlocks {

    private static $instance;

    /**
     * ZoloBlocks Instance
     */
    public static function get_instance() {

        if ( !isset( self::$instance ) ) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Constructor
     */
    public function __construct() {
        $this->zolo_constants();

        if ( !version_compare( ZOLO_WP_VERSION, '6.2', '>=' ) ) {
            add_action( 'admin_notices', [Notice::class, 'zolo_check_wp_version'] );
        } elseif ( !version_compare( ZOLO_PHP_VERSION, '7.4', '>=' ) ) {
            add_action( 'admin_notices', [Notice::class, 'zolo_check_php_version'] );
        } elseif ( !function_exists( 'register_block_type' ) ) {
            add_action( 'admin_notices', [Notice::class, 'zolo_gutenberg_unavailable_notice'] );
        } else {
            $this->includes();
        }

        //Run Maintainance
        Maintenance::getInstance();
    }

    /**
     * Define Constants
     */
    public function zolo_constants() {
        define( 'ZOLO_FILE', __FILE__ );
        define( 'ZOLO_DIR', __DIR__ );
        define( 'ZOLO_NAMESPACE', 'zoloblocks' );
        define( 'ZOLO_SLUG', 'zoloblocks' );
        define( 'ZOLO_VERSION', '2.8.10' );
        define( 'ZOLO_DIR_PATH', plugin_dir_path( __FILE__ ) );
        define( 'ZOLO_ADMIN_URL', plugin_dir_url( __FILE__ ) );
        define( 'ZOLO_WP_VERSION', get_bloginfo( 'version' ) );
        define( 'ZOLO_PHP_VERSION', phpversion() );
    }

    /**
     * Include required files
     */
    public function includes() {
        require_once trailingslashit( ZOLO_DIR_PATH ) . 'includes/zoloblocks-loader.php';
    }

}

/**
 * Initialize the ZoloBlocks
 */
ZoloBlocks::get_instance();
