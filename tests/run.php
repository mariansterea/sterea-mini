<?php
require __DIR__ . '/helpers.php';
wp_set_current_user( 1 );
STM_Bookings::maybe_install();
foreach ( glob( __DIR__ . '/test-*.php' ) as $f ) {
	require $f;
}
reset_all();
echo "\n" . $GLOBALS['t_ok'] . ' reușite, ' . count( $GLOBALS['t_bad'] ) . " picate\n";
foreach ( $GLOBALS['t_bad'] as $n ) {
	echo "  - $n\n";
}
exit( $GLOBALS['t_bad'] ? 1 : 0 );
