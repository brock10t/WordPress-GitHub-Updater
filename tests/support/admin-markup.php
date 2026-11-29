<?php
/** Focused structural checks for generated admin fragments; not an accessibility audit. */
function check_admin_markup( string $html ): void {
 preg_match_all( '/\sid="([^"]+)"/', $html, $ids );
 if ( count( $ids[1] ) !== count( array_unique( $ids[1] ) ) ) { throw new RuntimeException( 'Duplicate admin element IDs.' ); }
 preg_match_all( '/\s(?:for|aria-describedby|aria-labelledby)="([^"]+)"/', $html, $references );
 foreach ( $references[1] as $reference ) {
  foreach ( explode( ' ', $reference ) as $id ) {
   if ( ! in_array( $id, $ids[1], true ) ) { throw new RuntimeException( 'Missing admin label/description target: ' . $id ); }
  }
 }
 preg_match_all( '/<(?:input|button)\b[^>]*aria-label="([^"]+)"[^>]*>/', $html, $labels );
 if ( count( $labels[1] ) !== count( array_unique( $labels[1] ) ) ) { throw new RuntimeException( 'Repeated row action accessible names.' ); }
}
