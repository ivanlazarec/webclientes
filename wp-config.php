<?php
define( 'WP_CACHE', true );

/**
 * The base configuration for WordPress
 *
 * The wp-config.php creation script uses this file during the installation.
 * You don't have to use the web site, you can copy this file to "wp-config.php"
 * and fill in the values.
 *
 * This file contains the following configurations:
 *
 * * Database settings
 * * Secret keys
 * * Database table prefix
 * * Localized language
 * * ABSPATH
 *
 * @link https://wordpress.org/support/article/editing-wp-config-php/
 *
 * @package WordPress
 */

// ** Database settings - You can get this info from your web host ** //
/** The name of the database for WordPress */
define( 'DB_NAME', 'u460517132_39vtc' );

/** Database username */
define( 'DB_USER', 'u460517132_o6iFe' );

/** Database password */
define( 'DB_PASSWORD', '1NNNYipmXc' );

/** Database hostname */
define( 'DB_HOST', '127.0.0.1' );

/** Database charset to use in creating database tables. */
define( 'DB_CHARSET', 'utf8' );

/** The database collate type. Don't change this if in doubt. */
define( 'DB_COLLATE', '' );

/**#@+
 * Authentication unique keys and salts.
 *
 * Change these to different unique phrases! You can generate these using
 * the {@link https://api.wordpress.org/secret-key/1.1/salt/ WordPress.org secret-key service}.
 *
 * You can change these at any point in time to invalidate all existing cookies.
 * This will force all users to have to log in again.
 *
 * @since 2.6.0
 */
define( 'AUTH_KEY',          'B_rgqt?*6MFK|{( eVwPJ(FjN>}I#?G+;]=r`u|n3<l;!QrNo7YV<hc=`E8ozEb4' );
define( 'SECURE_AUTH_KEY',   'jTdUz+/b5+D>%iX1xn1,b$|xQnRoDX@Vv`[Tx[E>TLlR$a+0 8VSUiaz#/vAN *E' );
define( 'LOGGED_IN_KEY',     'm2PoPl{Y{gOs3vIVZxM UggT,, OS],4}MK?54wWB3dtSivhlZE~MoszdRSuMj!R' );
define( 'NONCE_KEY',         's5de?pJrc_c$$I:Xva+((W3&L`!L`%3u-rUzh[{a^6cw5wewL#FMf] t5`&U?rpq' );
define( 'AUTH_SALT',         'k:S<<r:K?k~-<N(+L+z!0%Sk:w9oaQiiML[WG=CdxIWh@KdFY=N`Uh>/5oA%9v&m' );
define( 'SECURE_AUTH_SALT',  ']IEKE``s}U^94(>6aMdry;(u)aUM{{]<hhF${Y(^#h^=xqv[Kpk##{nL(x,0x4W}' );
define( 'LOGGED_IN_SALT',    'jpl~4M6/9:1)J~]tZWF1<lv2_ni9N8,)|>J=KmOsui-a-yb~f# ~84oFWCcEPS0,' );
define( 'NONCE_SALT',        'uCC3{-OtrJf21z72/Nk=I0h2S-(+7ZvRxiKX0kQ1N,|Qgj5Y1a?<DZPg4pSoRObd' );
define( 'WP_CACHE_KEY_SALT', 'D,VQI#}nRdYrQ&^`=:^2JrY#>.nKTMnd.v,tL- e} jN@#0ZL%h9ZmVL$mQSs]gz' );


/**#@-*/

/**
 * WordPress database table prefix.
 *
 * You can have multiple installations in one database if you give each
 * a unique prefix. Only numbers, letters, and underscores please!
 */
$table_prefix = 'wp_';


/* Add any custom values between this line and the "stop editing" line. */



/**
 * For developers: WordPress debugging mode.
 *
 * Change this to true to enable the display of notices during development.
 * It is strongly recommended that plugin and theme developers use WP_DEBUG
 * in their development environments.
 *
 * For information on other constants that can be used for debugging,
 * visit the documentation.
 *
 * @link https://wordpress.org/support/article/debugging-in-wordpress/
 */
if ( ! defined( 'WP_DEBUG' ) ) {
	define( 'WP_DEBUG', false );
}

define( 'FS_METHOD', 'direct' );
define( 'COOKIEHASH', 'd0956ef3727fb38eb3476a3f12405f71' );
define( 'WP_AUTO_UPDATE_CORE', 'minor' );
/* That's all, stop editing! Happy publishing. */

/** Absolute path to the WordPress directory. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/** Sets up WordPress vars and included files. */
require_once ABSPATH . 'wp-settings.php';
