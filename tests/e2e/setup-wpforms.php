<?php
$form_id = wpforms()->obj( 'form' )->add( 'Contact WPForms' );
$data = array(
	'id' => $form_id,
	'field_id' => 3,
	'fields' => array(
		1 => array( 'id' => 1, 'type' => 'name', 'label' => 'Name', 'format' => 'simple', 'required' => '1' ),
		2 => array( 'id' => 2, 'type' => 'email', 'label' => 'Email', 'required' => '1' ),
	),
	'settings' => array( 'form_title' => 'Contact WPForms', 'antispam' => '0', 'antispam_v3' => '0', 'ajax_submit' => '1', 'store_spam_entries' => '0' ),
);
wpforms()->obj( 'form' )->update( $form_id, $data );
wp_update_post( array( 'ID' => get_page_by_path( 'wpforms-page' )->ID, 'post_content' => '[wpforms id="' . $form_id . '"]' ) );
echo $form_id, "\n";
